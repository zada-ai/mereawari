<?php

namespace Modules\Courier\Services;

use Modules\Courier\Support\SourceLink;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Courier\Enums\CourierDispatchMode;
use Modules\Courier\Enums\CourierOrderChannel;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Enums\CourierParcelStatus;
use Modules\Courier\Enums\CourierServiceLevel;
use Modules\Courier\Enums\CourierStopStatus;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Support\CourierNotificationCopy;
use Modules\Courier\Models\CourierParcel;
use Modules\Courier\Models\CourierStop;

/**
 * @group Courier-Service-Order
 *
 * Creates a courier job (header + stops + parcels) from a customer or dispatcher payload.
 */
class CourierOrderService
{
    public const CANCELLED_BY_CUSTOMER = 'customer';
    public const CANCELLED_BY_DISPATCHER = 'dispatcher';
    public const CANCELLED_BY_SYSTEM = 'system';

    /**
     * Who can cancel a job the driver has already turned up for and owe them for the wasted trip.
     * A system cancellation (expiry, housekeeping) never does: the driver was not involved.
     */
    public const COMPENSATED_CANCELLERS = [self::CANCELLED_BY_DISPATCHER, self::CANCELLED_BY_CUSTOMER];

    /** Scheduled jobs further out than this stay "placed" until courier:publish-scheduled picks them up. */
    private const PUBLISH_LEAD_MINUTES = 60;

    public function __construct(
        private readonly CourierQuoteService $quotes,
        private readonly CourierPoolService $pool,
        private readonly CourierSettingsService $settings,
        private readonly CourierPaymentService $payments,
        private readonly CourierEarningsService $earnings,
        private readonly CourierCancellationFeeService $cancellationFees,
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload  stops[] in route order; parcels[] reference stops by
     *                                         pickup_index / dropoff_index into that list.
     *
     * @throws CourierException
     */
    public function create(array $payload): CourierOrder
    {
        // Idempotent retry: the same customer + token returns the job already placed.
        if (! empty($payload['client_token']) && ! empty($payload['user_id'])) {
            $existing = CourierOrder::query()
                ->where('user_id', $payload['user_id'])
                ->where('client_token', $payload['client_token'])
                ->first();

            if ($existing) {
                return $existing->load(['stops', 'parcels']);
            }
        }

        // A job serving another module's record: one job per (source, leg), whatever happens twice.
        if ($existing = $this->existingForSource($payload)) {
            return $existing->load(['stops', 'parcels']);
        }

        $stops = array_values($payload['stops'] ?? []);
        $parcels = array_values($payload['parcels'] ?? []);

        $this->assertLimits($stops, $parcels);
        $this->payments->assertPayable(
            (string) ($payload['payment_method'] ?? 'cash'),
            (string) ($payload['payer'] ?? 'sender'),
            isset($payload['user_id']) ? (int) $payload['user_id'] : null,
            (float) collect($stops)->sum(fn ($s) => (float) ($s['cod_amount'] ?? 0)),
        );
        $this->assertParcelRefs($stops, $parcels);
        $tip = round((float) ($payload['tip_amount'] ?? 0), 2);
        app(CourierTipService::class)->assertCheckoutTip(
            $tip,
            (string) ($payload['payment_method'] ?? 'cash'),
            isset($payload['user_id']) ? (int) $payload['user_id'] : null,
        );

        $codAmount = (float) collect($stops)->sum(fn ($s) => (float) ($s['cod_amount'] ?? 0));
        $serviceLevel = $payload['service_level'] ?? CourierServiceLevel::Standard->value;
        $scheduledAt = ! empty($payload['scheduled_at']) ? now()->parse($payload['scheduled_at']) : null;
        if ($serviceLevel === CourierServiceLevel::Scheduled->value && ! $scheduledAt) {
            throw new CourierException('missing_schedule', 'A scheduled job needs a pickup time.');
        }

        $promoCode = trim((string) ($payload['promo_code'] ?? ''));
        if ($promoCode !== '' && ($payload['payment_method'] ?? null) === CourierPaymentService::PLATFORM_FUNDED) {
            throw new CourierException('promo_not_eligible', 'Promo codes do not apply to this kind of job.');
        }

        $quote = $this->quotes->quote([
            'stops' => $stops,
            'parcels' => $parcels,
            'zone_id' => $payload['zone_id'] ?? null,
            'vehicle_type_id' => $payload['vehicle_type_id'] ?? null,
            'service_level' => $serviceLevel,
            'cod_amount' => $codAmount,
            'promo_code' => $promoCode !== '' ? $promoCode : null,
            'user_id' => $payload['user_id'] ?? null,
        ]);

        // A platform-funded job is created at the price the customer was shown, not today's price.
        if (isset($payload['fee_override'])) {
            if (($payload['payment_method'] ?? null) !== CourierPaymentService::PLATFORM_FUNDED) {
                throw new CourierException('fee_override_not_allowed', 'Only platform-funded jobs can carry a fixed fee.');
            }
            $fee = $payload['fee_override'];
            $quote['total_price'] = round((float) ($fee['total_price'] ?? $quote['total_price']), 2);
            $quote['driver_amount'] = round((float) ($fee['driver_amount'] ?? $quote['driver_amount']), 2);
            $quote['platform_amount'] = round(max($quote['total_price'] - $quote['driver_amount'], 0), 2);
        }

        try {
            $order = DB::transaction(function () use ($payload, $stops, $parcels, $quote, $codAmount, $serviceLevel, $scheduledAt, $tip) {
                $order = CourierOrder::query()->create([
                    'user_id' => $payload['user_id'] ?? null,
                    'created_by_admin_id' => $payload['created_by_admin_id'] ?? null,
                    'zone_id' => $payload['zone_id'] ?? null,
                    'vehicle_type_id' => $payload['vehicle_type_id'] ?? null,
                    'order_no' => $this->nextOrderNo(),
                    'client_token' => $payload['client_token'] ?? null,
                    // An online payment is asked for first: the job waits unpaid and is offered to drivers once paid.
                    'status' => (($payload['payment_method'] ?? 'cash') === CourierPaymentService::ONLINE
                        ? CourierOrderStatus::PendingPayment : CourierOrderStatus::Placed)->value,
                    'channel' => $payload['channel'] ?? CourierOrderChannel::App->value,
                    'dispatch_mode' => $payload['dispatch_mode'] ?? (get_settings('courier_default_dispatch_mode') ?: CourierDispatchMode::Pool->value),
                    'service_level' => $serviceLevel,
                    'scheduled_at' => $scheduledAt,
                    'distance_km' => $quote['distance_km'],
                    'base_fare' => $quote['base_fare'],
                    'distance_fare' => $quote['distance_fare'],
                    'extra_stop_fare' => $quote['extra_stop_fare'],
                    'size_fare' => $quote['size_fare'],
                    'surcharge' => $quote['surcharge'],
                    'cod_fee' => $quote['cod_fee'] ?? 0,
                    'tip_amount' => $tip,
                    'discount' => $quote['discount'],
                    'promo_code_id' => $quote['promo_code_id'],
                    'promo_code' => $quote['promo_code'],
                    'service_tax' => $quote['service_tax'],
                    'total_price' => $quote['total_price'],
                    'driver_amount' => $quote['driver_amount'],
                    'platform_amount' => $quote['platform_amount'],
                    'payment_method' => $payload['payment_method'] ?? 'cash',
                    'payer' => $payload['payer'] ?? 'sender',
                    'cod_amount' => $codAmount,
                    'declared_value' => (float) collect($parcels)->sum(fn ($p) => (float) ($p['declared_value'] ?? 0)),
                    'pod_requirements' => $this->normalisePod($payload['pod_requirements'] ?? null),
                    'notes' => $payload['notes'] ?? null,
                    'source_type' => $payload['source_type'] ?? null,
                    'source_id' => isset($payload['source_id']) ? (string) $payload['source_id'] : null,
                    'leg' => ! empty($payload['source_type']) ? ($payload['leg'] ?? 'forward') : null,
                    'pool_window_minutes' => $payload['pool_window_minutes'] ?? null,
                    // The goods cash belongs to the owning module's seller, never to the booking user: no
                    // sender payout is ever scheduled for these jobs.
                    'cod_payout_status' => ($payload['payment_method'] ?? null) === CourierPaymentService::PLATFORM_FUNDED ? 'platform_managed' : null,
                ]);

                $stopModels = [];
                foreach ($stops as $i => $stop) {
                    $stopModels[$i] = CourierStop::query()->create([
                        'courier_order_id' => $order->id,
                        'type' => $stop['type'],
                        'sequence' => $i + 1,
                        'address' => $stop['address'],
                        'latitude' => $stop['latitude'],
                        'longitude' => $stop['longitude'],
                        'contact_name' => $stop['contact_name'] ?? null,
                        'contact_mobile' => $stop['contact_mobile'] ?? null,
                        'instructions' => $stop['instructions'] ?? null,
                        'status' => CourierStopStatus::Pending->value,
                        'pod_requirements' => isset($stop['pod_requirements']) ? $this->normalisePod($stop['pod_requirements']) : null,
                        // Every drop-off gets a code so the sender/recipient can be sent it; enforcement
                        // depends on the stop's effective pod_requirements.
                        // A pickup code can be supplied (marketplace handover); otherwise only drop-offs get one.
                        'otp' => $stop['otp'] ?? ($stop['type'] === 'dropoff' ? (string) random_int(1000, 9999) : null),
                        'cod_amount' => (float) ($stop['cod_amount'] ?? 0),
                    ]);
                }

                foreach ($parcels as $i => $parcel) {
                    CourierParcel::query()->create([
                        'courier_order_id' => $order->id,
                        'pickup_stop_id' => $stopModels[$parcel['pickup_index']]->id,
                        'dropoff_stop_id' => $stopModels[$parcel['dropoff_index']]->id,
                        'size_tier_id' => $quote['parcel_size_tier_ids'][$i] ?? null,
                        'size_fare' => $quote['parcel_size_fares'][$i] ?? 0,
                        'category_id' => $quote['parcel_category_ids'][$i] ?? null,
                        'category_fare' => $quote['parcel_category_fares'][$i] ?? 0,
                        'description' => $parcel['description'] ?? null,
                        'weight_kg' => $parcel['weight_kg'] ?? null,
                        'length_cm' => $parcel['length_cm'] ?? null,
                        'width_cm' => $parcel['width_cm'] ?? null,
                        'height_cm' => $parcel['height_cm'] ?? null,
                        'declared_value' => (float) ($parcel['declared_value'] ?? 0),
                        'is_fragile' => (bool) ($parcel['is_fragile'] ?? false),
                        'photo' => $parcel['photo'] ?? null,
                        'status' => CourierParcelStatus::Pending->value,
                    ]);
                }

                if ($quote['promo_code_id']) {
                    app(CourierPromoService::class)->redeem($order, (int) $quote['promo_code_id'], (float) $quote['discount']);
                }

                if ($order->payment_method === 'wallet') {
                    $this->payments->chargeWallet($order);
                }

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two simultaneous submits with the same token: the loser rolled back (wallet included);
            // hand back the winner's job instead of an error.
            $existing = $this->existingForSource($payload) ?? (empty($payload['client_token']) ? null : CourierOrder::query()
                ->where('user_id', $payload['user_id'] ?? null)
                ->where('client_token', $payload['client_token'])
                ->first());

            if (! $existing) {
                throw $e;
            }

            return $existing->load(['stops', 'parcels']);
        }

        // Waiting for the gateway: nothing goes out until the payment is confirmed (see releaseAfterPayment).
        if ($order->status === CourierOrderStatus::PendingPayment->value) {
            return $order->fresh(['stops', 'parcels']);
        }

        $this->offerToDrivers($order);
        app(CourierCustomerNotificationService::class)->notify($order, CourierNotificationCopy::PLACED);

        return $order->fresh(['stops', 'parcels']);
    }

    /**
     * A confirmed online payment: the job is paid, becomes an ordinary placed job, and is offered to drivers
     * (or held for its scheduled time) exactly as a wallet or cash job is. Idempotent.
     */
    public function releaseAfterPayment(CourierOrder $order, ?string $paymentId = null): CourierOrder
    {
        $released = CourierOrder::query()->whereKey($order->id)
            ->where('status', CourierOrderStatus::PendingPayment->value)
            ->update(['status' => CourierOrderStatus::Placed->value, 'is_paid' => true, 'updated_at' => now()]);

        $fresh = CourierOrder::query()->findOrFail($order->id);
        if ($released !== 1) {
            return $fresh; // already released by the other callback
        }

        $this->offerToDrivers($fresh);
        app(CourierCustomerNotificationService::class)->notify($fresh, CourierNotificationCopy::PLACED);
        SourceLink::changed((string) $fresh->id);

        return $fresh->fresh(['stops', 'parcels']);
    }

    /** Pool jobs go out now (or when their scheduled time comes); dispatcher-assigned ones are not published. */
    private function offerToDrivers(CourierOrder $order): void
    {
        $publishNow = $order->dispatch_mode === CourierDispatchMode::Pool->value
            && (! $order->scheduled_at || $order->scheduled_at->lte(now()->addMinutes(self::PUBLISH_LEAD_MINUTES)));

        if ($publishNow) {
            $this->pool->publish($order);
        }
    }

    /**
     * Cancel a job that has not started. A job with a completed stop can no longer be
     * cancelled here: parcels are already in transit and need a failed/return flow instead.
     *
     * @throws CourierException
     */
    public function cancel(CourierOrder $order, ?string $reasonCode = null, string $by = self::CANCELLED_BY_SYSTEM, ?string $note = null): CourierOrder
    {
        return DB::transaction(function () use ($order, $reasonCode, $by, $note) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $cancellable = [CourierOrderStatus::PendingPayment, CourierOrderStatus::Placed, CourierOrderStatus::Pooled, CourierOrderStatus::Assigned, CourierOrderStatus::InProgress];
            if (! in_array($locked->statusEnum(), $cancellable, true)) {
                throw new CourierException('not_cancellable', 'This job is already finished.', 409);
            }
            if ($locked->stops()->where('status', CourierStopStatus::Completed->value)->exists()) {
                throw new CourierException('already_started', 'A stop is already completed, so this job can no longer be cancelled.', 409);
            }

            $driverId = $locked->claimed_by_driver_id;
            $locked->forceFill([
                'status' => CourierOrderStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancelled_by' => $by,
                'cancellation_reason_code' => $reasonCode,
                'cancellation_note' => $note,
            ])->save();

            $locked->stops()->whereIn('status', [CourierStopStatus::Pending->value, CourierStopStatus::Arrived->value])
                ->update(['status' => CourierStopStatus::Failed->value, 'failure_reason_code' => 'job_cancelled', 'completed_at' => now()]);
            $locked->parcels()->update(['status' => CourierParcelStatus::Failed->value]);

            if ($driverId) {
                \Modules\Courier\Models\CourierClaimHistory::query()->create([
                    'courier_order_id' => $locked->id,
                    'driver_id' => $driverId,
                    'action' => \Modules\Courier\Enums\CourierClaimAction::Released->value,
                    'reason' => 'job_cancelled',
                    'penalty_amount' => 0,
                    'created_at' => now(),
                ]);
            }

            // A customer who walks away after a driver took the job pays a fee, kept out of the refund.
            $fee = $this->cancellationFees->feeFor($locked, $by);
            if ($fee > 0) {
                $locked->forceFill(['cancellation_fee' => $fee])->save();
            }
            $this->payments->refundWallet($locked, $fee);
            // Refunded in full: the customer may use their promo code again. (A kept cancellation fee keeps it used.)
            app(CourierPromoService::class)->release($locked);

            // Pulling a job the driver has already turned up for costs the driver a trip, whether the
            // dispatcher or the customer did it. After commit, and never allowed to undo the
            // cancellation; courier:settle-pending retries.
            if ($driverId && in_array($by, self::COMPENSATED_CANCELLERS, true)) {
                DB::afterCommit(function () use ($locked) {
                    try {
                        $this->earnings->payCalloutFee($locked->fresh());
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error('Courier call-out fee failed after cancellation', ['order_id' => $locked->id, 'error' => $e->getMessage()]);
                    }
                });
            }

            SourceLink::changed((string) $locked->id);

            // The customer cancelling knows; anyone else cancelling (a dispatcher, the system) tells them.
            if ($by !== self::CANCELLED_BY_CUSTOMER) {
                app(CourierCustomerNotificationService::class)->notify($locked, CourierNotificationCopy::CANCELLED);
            }

            return $locked->fresh(['stops', 'parcels']);
        });
    }

    /** The job already made for this source record and leg, if any. */
    private function existingForSource(array $payload): ?CourierOrder
    {
        if (empty($payload['source_type']) || ! isset($payload['source_id'])) {
            return null;
        }

        return CourierOrder::query()
            ->where('source_type', $payload['source_type'])
            ->where('source_id', (string) $payload['source_id'])
            ->where('leg', $payload['leg'] ?? 'forward')
            ->first();
    }

    /** @return array{photo: bool, otp: bool, signature: bool} */
    private function normalisePod(?array $requested): array
    {
        $defaults = $this->settings->defaultPodRequirements();

        return [
            'photo' => (bool) ($requested['photo'] ?? $defaults['photo']),
            'otp' => (bool) ($requested['otp'] ?? $defaults['otp']),
            'signature' => (bool) ($requested['signature'] ?? $defaults['signature']),
        ];
    }

    private function assertLimits(array $stops, array $parcels): void
    {
        if (count($stops) > $this->settings->int('courier_max_stops_per_job', 10)) {
            throw new CourierException('too_many_stops', 'Too many stops on one job.');
        }
        if (count($parcels) > $this->settings->int('courier_max_parcels_per_job', 20)) {
            throw new CourierException('too_many_parcels', 'Too many parcels on one job.');
        }
    }

    /** Parcels must point at a pickup and a LATER drop-off in the route. */
    private function assertParcelRefs(array $stops, array $parcels): void
    {
        foreach ($parcels as $parcel) {
            $p = $parcel['pickup_index'] ?? null;
            $d = $parcel['dropoff_index'] ?? null;

            if (! isset($stops[$p], $stops[$d]) || $stops[$p]['type'] !== 'pickup' || $stops[$d]['type'] !== 'dropoff' || $p >= $d) {
                throw new CourierException('invalid_parcel_route', 'Each parcel needs a pickup stop followed by a drop-off stop.');
            }
        }
    }

    private function nextOrderNo(): string
    {
        do {
            $no = 'CR'.now()->format('ymd').strtoupper(Str::random(5));
        } while (CourierOrder::query()->where('order_no', $no)->exists());

        return $no;
    }
}
