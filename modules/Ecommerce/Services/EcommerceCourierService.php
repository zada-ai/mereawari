<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Enums\CourierStopStatus;
use Modules\Courier\Enums\CourierStopType;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceOrderEvent;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-Courier
 *
 * The bridge between a packed sub-order and the Courier module.
 *
 * Packing hands the share to a courier job (platform funded: the customer already paid, or owes the whole amount
 * in cash at the door). From then on the Courier job is the source of truth for movement and this service mirrors
 * it onto the sub-order. Every step is idempotent and safe to repeat, because it is driven both by Courier's
 * after-commit events and by a repair sweep that catches any event that never arrived:
 *
 *   job offered to drivers         -> awaiting_courier        job claimed            -> courier_assigned
 *   pickup stop completed          -> out_for_delivery        job completed          -> delivered
 *   delivery stop failed           -> delivery_failed (+ refund by fault, + a return job back to the seller)
 *   pickup failed / nobody took it -> courier_unavailable     (admin re-offers it, or the customer cancels free)
 *
 * Courier is an optional dependency: with it missing or switched off nothing here runs and a packed share simply
 * stays packed.
 */
class EcommerceCourierService
{
    public const SOURCE = 'ecommerce_sub_order';

    /** Failure reasons a driver records at the drop-off that are the customer's doing. */
    /** `delivery_failure_code` of a parcel an admin wrote off. */
    public const LOST = 'lost';

    public const CUSTOMER_FAULT_REASONS = ['recipient_unavailable', 'recipient_refused', 'wrong_address'];

    private const FORWARD_FROM = [Status::Packed, Status::AwaitingCourier, Status::CourierAssigned, Status::OutForDelivery, Status::CourierUnavailable];

    public function __construct(
        private readonly EcommerceRefundService $refunds,
        private readonly EcommerceInventoryService $inventory,
    ) {
    }

    /** Is delivery by Courier switched on and installed? */
    public static function enabled(): bool
    {
        if (! class_exists(\Modules\Courier\Services\CourierOrderService::class)
            || ! Schema::hasTable('courier_orders')
            || ! Schema::hasColumn('courier_orders', 'source_type')) {
            return false;
        }
        if ((int) get_settings(config('courier.setting_key', 'courier-delivery-addon')) !== 1) {
            return false;
        }
        $setting = get_settings('ecommerce_use_courier');

        return $setting === null || $setting === '' || (int) $setting === 1;
    }

    // ------------------------------------------------------------- handing over

    /**
     * Create the courier job for a packed share. Safe to call again: the job is unique per (sub-order, leg), a
     * share that already has one is left alone, and a failure leaves the share `packed` for the sweep to retry.
     */
    public function handoff(int $subOrderId): ?EcommerceSubOrder
    {
        if (! self::enabled()) {
            return null;
        }
        $sub = EcommerceSubOrder::query()->with(['order', 'store.user'])->find($subOrderId);
        if (! $sub || $sub->courier_order_id || ! in_array($sub->status, [Status::Packed, Status::CourierUnavailable], true)) {
            return $sub;
        }

        $leg = $this->nextLeg($sub);

        try {
            $job = app(\Modules\Courier\Services\CourierOrderService::class)->create($this->forwardPayload($sub, $leg));
        } catch (CourierException $e) {
            Log::warning('Ecommerce courier handoff failed', ['sub_order_id' => $sub->id, 'code' => $e->errorCode, 'message' => $e->getMessage()]);
            $this->event($sub, 'courier_handoff_failed', 'system', $e->getMessage());

            return $sub;
        } catch (\Throwable $e) {
            Log::error('Ecommerce courier handoff crashed', ['sub_order_id' => $sub->id, 'message' => $e->getMessage()]);

            return $sub;
        }

        DB::transaction(function () use ($sub, $job) {
            $locked = EcommerceSubOrder::query()->whereKey($sub->id)->lockForUpdate()->first();
            // Creating the job already announces it (CourierSourceChanged), so a sync may have linked the share and
            // moved its status before we get here: still record the handoff, and only move the status if it is unmoved.
            if (! $locked || ! in_array($locked->status, self::FORWARD_FROM, true) || ($locked->courier_order_id && $locked->courier_order_id !== $job->id)) {
                return;
            }
            $pickup = $job->stops->firstWhere('type', CourierStopType::Pickup->value);
            $fields = [
                'courier_order_id' => $job->id,
                'handed_off_at' => now(),
                'pickup_code' => $pickup?->otp,
                'courier_unavailable_at' => null,
            ];
            if (in_array($locked->status, [Status::Packed, Status::CourierUnavailable], true)) {
                $fields += ['status' => Status::AwaitingCourier, 'driver_name' => null];
            }
            $locked->update($fields);
            $this->event($locked, 'handed_to_courier', 'system', null, ['courier_order_id' => $job->id]);
        });

        // The job may already have moved on (claimed instantly): bring the share up to date.
        $this->sync((string) $sub->id);

        return $sub->fresh();
    }

    /** @return array<string, mixed> */
    private function forwardPayload(EcommerceSubOrder $sub, string $leg): array
    {
        $order = $sub->order;
        $store = $sub->store;
        $cod = $order->payment_method === 'cod';
        $pickupCode = $sub->pickup_code ?: str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $codeOn = self::deliveryCodeEnabled();
        if ($codeOn && ! $sub->delivery_code) {
            // Placed while the code was off: the customer needs to be able to read it in the app.
            $sub->forceFill(['delivery_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT)])->save();
        }
        $dropCode = $codeOn ? $sub->delivery_code : null;

        return [
            'source_type' => self::SOURCE,
            'source_id' => (string) $sub->id,
            'leg' => $leg,
            'user_id' => null,
            'channel' => 'ecommerce',
            'zone_id' => $order->zone_id,
            'payment_method' => 'platform_funded',
            'payer' => 'sender',
            'service_level' => 'standard',
            'dispatch_mode' => 'pool',
            'pool_window_minutes' => self::poolMinutes(),
            'notes' => 'Marketplace order '.$sub->sub_order_no,
            'fee_override' => $sub->courier_total_price !== null && $sub->courier_driver_amount !== null
                ? ['total_price' => $sub->courier_total_price, 'driver_amount' => $sub->courier_driver_amount]
                : null,
            'stops' => [
                [
                    'type' => 'pickup',
                    'address' => trim(($store->address ?? '').' '.($store->city ?? '')),
                    'latitude' => (float) $store->latitude,
                    'longitude' => (float) $store->longitude,
                    'contact_name' => $store->name,
                    'contact_mobile' => $store->user?->mobile,
                    'instructions' => 'Order '.$sub->sub_order_no.': ask the seller for the pickup code.',
                    'otp' => $pickupCode,
                    'pod_requirements' => ['photo' => false, 'otp' => true, 'signature' => false],
                ],
                [
                    'type' => 'dropoff',
                    'address' => $order->delivery_address,
                    'latitude' => (float) $order->delivery_latitude,
                    'longitude' => (float) $order->delivery_longitude,
                    'contact_name' => $order->contact_name,
                    'contact_mobile' => $order->contact_phone,
                    'instructions' => 'Order '.$sub->sub_order_no.($codeOn ? ': ask the customer for the delivery code.' : ': hand the parcel to the customer.').($cod ? ' Collect '.number_format((float) $sub->total, 2).' in cash.' : ''),
                    'otp' => $dropCode,
                    // Cash on delivery: the customer owes this share's whole total, the platform pays everyone later.
                    'cod_amount' => $cod ? (float) $sub->total : 0,
                    'pod_requirements' => ['photo' => false, 'otp' => $codeOn, 'signature' => false],
                ],
            ],
            'parcels' => [[
                'pickup_index' => 0,
                'dropoff_index' => 1,
                'description' => 'Marketplace order '.$sub->sub_order_no,
                'weight_kg' => $sub->parcel_weight_grams ? round($sub->parcel_weight_grams / 1000, 3) : null,
                'declared_value' => (float) $sub->items_total,
            ]],
        ];
    }

    private function nextLeg(EcommerceSubOrder $sub): string
    {
        $made = CourierOrder::query()->where('source_type', self::SOURCE)->where('source_id', (string) $sub->id)->where('leg', 'like', 'forward%')->count();

        return $made === 0 ? 'forward' : 'forward_'.($made + 1);
    }

    /** Whether the customer must give a code to the courier at the door (an admin setting, on by default). */
    public static function deliveryCodeEnabled(): bool
    {
        return (string) (get_settings('ecommerce_delivery_code_enabled') ?? '1') !== '0';
    }

    public static function poolMinutes(): int
    {
        return max((int) (get_settings('ecommerce_courier_pool_minutes') ?: 30), 1);
    }

    // ----------------------------------------------------------------- mirroring

    /**
     * Bring a share in line with its courier jobs. Reads the job(s); never trusts the event that triggered it.
     */
    public function sync(string $sourceId): void
    {
        if (! self::enabled()) {
            return;
        }
        $returnToStart = false;

        DB::transaction(function () use ($sourceId, &$returnToStart) {
            $sub = EcommerceSubOrder::query()->whereKey($sourceId)->lockForUpdate()->first();
            if (! $sub) {
                return;
            }

            if (in_array($sub->status, self::FORWARD_FROM, true)) {
                $returnToStart = $this->syncForward($sub);
            } elseif ($sub->status === Status::ReturningToSeller) {
                $this->syncReturn($sub);
            }
        });

        if ($returnToStart) {
            $this->startReturn((int) $sourceId);
        }
    }

    /** @return bool whether a return job should be started (a delivery just failed with the goods on board) */
    private function syncForward(EcommerceSubOrder $sub): bool
    {
        // The linked job is authoritative (jobs made in the same second have no reliable order); the newest one is
        // used only until a link exists.
        $query = CourierOrder::query()->where('source_type', self::SOURCE)->where('source_id', (string) $sub->id)->where('leg', 'like', 'forward%')
            ->with(['stops', 'driver']);
        $job = $sub->courier_order_id
            ? (clone $query)->whereKey($sub->courier_order_id)->first()
            : null;
        // Newest attempt = highest leg number (`forward`, `forward_2`, ...); timestamps tie within a second.
        $job ??= $query->get()->sortByDesc(fn ($j) => $j->leg === 'forward' ? 1 : (int) substr((string) $j->leg, 8))->first();
        if (! $job) {
            return false;
        }
        if ($sub->courier_order_id !== $job->id) {
            $sub->courier_order_id = $job->id;
        }

        $pickup = $job->stops->firstWhere('type', CourierStopType::Pickup->value);
        $drop = $job->stops->firstWhere('type', CourierStopType::Dropoff->value);
        $pickedUp = $pickup?->status === CourierStopStatus::Completed->value;
        $driverName = $job->driver?->name;

        $status = CourierOrderStatus::from($job->status);
        $target = match (true) {
            $status === CourierOrderStatus::Completed => Status::Delivered,
            $status->isTerminal() && $pickedUp && $drop?->status === CourierStopStatus::Failed->value => Status::DeliveryFailed,
            $status->isTerminal() => Status::CourierUnavailable,
            $pickedUp => Status::OutForDelivery,
            $job->claimed_by_driver_id !== null => Status::CourierAssigned,
            default => Status::AwaitingCourier,
        };

        if ($driverName && $sub->driver_name !== $driverName) {
            $sub->driver_name = $driverName;
        }
        if ($target === $sub->status) {
            if ($sub->isDirty()) {
                $sub->save();
            }

            return false;
        }

        $now = now();
        $from = $sub->status;
        $sub->status = $target;
        $startReturn = false;

        switch ($target) {
            case Status::AwaitingCourier:
                $sub->driver_name = null;   // re-pooled: the earlier driver is gone
                $sub->courier_unavailable_at = null;
                break;
            case Status::OutForDelivery:
                $sub->picked_up_at ??= $now;
                break;
            case Status::Delivered:
                $sub->delivered_at ??= $now;
                // The return window starts and the seller is credited (kept in this transaction, idempotent).
                app(EcommerceReturnService::class)->onDelivered($sub);
                break;
            case Status::CourierUnavailable:
                $sub->courier_unavailable_at ??= $now;
                $sub->delivery_failure_code = $pickup?->failure_reason_code ?: ($status->value === 'expired' ? 'no_courier' : $status->value);
                break;
            case Status::DeliveryFailed:
                $code = (string) ($drop?->failure_reason_code ?: 'delivery_failed');
                $sub->delivered_at = null;
                $sub->delivery_failed_at = $now;
                $sub->delivery_failure_code = $code;
                $sub->delivery_fault = in_array($code, self::CUSTOMER_FAULT_REASONS, true) ? 'customer' : 'platform';
                $startReturn = true;
                break;
            default:
                break;
        }
        $sub->save();

        $this->event($sub, $target->value, 'courier', $target === Status::DeliveryFailed ? $sub->delivery_failure_code : null, ['from' => $from->value, 'courier_order_id' => $job->id]);

        if ($target === Status::DeliveryFailed) {
            $this->refundFailedDelivery($sub);
        }

        $type = $target->value;
        $subId = $sub->id;
        DB::afterCommit(fn () => app(EcommerceOrderNotifier::class)->handle(EcommerceSubOrder::query()->find($subId), $type));

        return $startReturn;
    }

    private function syncReturn(EcommerceSubOrder $sub): void
    {
        if (! $sub->courier_return_order_id) {
            return;
        }
        $job = CourierOrder::query()->find($sub->courier_return_order_id);
        if (! $job || CourierOrderStatus::from($job->status) !== CourierOrderStatus::Completed) {
            return;   // an unfinished or failed return stays "returning": the admin page flags a stalled one
        }

        $sub->update(['status' => Status::ReturnedToSeller, 'returned_at' => now()]);
        // The goods are back on the seller's shelf.
        $this->inventory->restock($this->quantities($sub));
        $this->event($sub, 'returned_to_seller', 'courier');

        $subId = $sub->id;
        DB::afterCommit(fn () => app(EcommerceOrderNotifier::class)->handle(EcommerceSubOrder::query()->find($subId), 'returned_to_seller'));
    }

    // ------------------------------------------------------------ failed delivery

    /**
     * The customer's side of a failed delivery, by who was at fault. Customer's doing: they get the goods back to
     * the seller and their money minus the forward shipping they caused. Ours: everything. Cash orders collected
     * nothing, so there is nothing to give back. Applied once, under the share's lock, when it first fails.
     */
    private function refundFailedDelivery(EcommerceSubOrder $sub): void
    {
        $order = $sub->order()->first();
        if (! $order) {
            return;
        }
        // Their own doing: the delivery charge and the platform fee stay, the rest goes back.
        $kept = $sub->delivery_fault === 'customer' ? round((float) $sub->shipping_fee + (float) $sub->platform_fee, 2) : 0.0;
        $keepShipping = $kept > 0;
        $amount = $keepShipping ? round((float) $sub->total - $kept, 2) : (float) $sub->total;

        $this->refunds->refundSubOrder($sub, $order, 'system', 'Delivery failed ('.$sub->delivery_failure_code.')', $amount);
    }

    /**
     * Send the goods back: a platform-funded job from the customer's address to the seller, handed to the driver who
     * still has the parcel when possible. Idempotent per share (one return leg).
     */
    public function startReturn(int $subOrderId): void
    {
        if (! self::enabled()) {
            return;
        }
        $sub = EcommerceSubOrder::query()->with(['order', 'store.user'])->find($subOrderId);
        // A parcel an admin wrote off as lost has nothing to send back.
        if (! $sub || $sub->status !== Status::DeliveryFailed || $sub->courier_return_order_id || $sub->delivery_failure_code === self::LOST) {
            return;
        }
        $order = $sub->order;
        $store = $sub->store;
        $forward = CourierOrder::query()->find($sub->courier_order_id);

        try {
            $job = app(\Modules\Courier\Services\CourierOrderService::class)->create([
                'source_type' => self::SOURCE,
                'source_id' => (string) $sub->id,
                'leg' => 'return',
                'user_id' => null,
                'channel' => 'ecommerce',
                'zone_id' => $order->zone_id,
                'payment_method' => 'platform_funded',
                'payer' => 'sender',
                'service_level' => 'standard',
                'dispatch_mode' => 'pool',
                'pool_window_minutes' => self::poolMinutes(),
                'notes' => 'Return to seller: order '.$sub->sub_order_no,
                'fee_override' => $sub->courier_total_price !== null && $sub->courier_driver_amount !== null
                    ? ['total_price' => $sub->courier_total_price, 'driver_amount' => $sub->courier_driver_amount]
                    : null,
                'stops' => [
                    [
                        'type' => 'pickup',
                        'address' => $order->delivery_address,
                        'latitude' => (float) $order->delivery_latitude,
                        'longitude' => (float) $order->delivery_longitude,
                        'contact_name' => $order->contact_name,
                        'contact_mobile' => $order->contact_phone,
                        'instructions' => 'Undelivered order '.$sub->sub_order_no.' going back to the seller.',
                        'pod_requirements' => ['photo' => false, 'otp' => false, 'signature' => false],
                    ],
                    [
                        'type' => 'dropoff',
                        'address' => trim(($store->address ?? '').' '.($store->city ?? '')),
                        'latitude' => (float) $store->latitude,
                        'longitude' => (float) $store->longitude,
                        'contact_name' => $store->name,
                        'contact_mobile' => $store->user?->mobile,
                        'instructions' => 'Returned order '.$sub->sub_order_no.'.',
                        'cod_amount' => 0,
                        'pod_requirements' => ['photo' => true, 'otp' => false, 'signature' => false],
                    ],
                ],
                'parcels' => [[
                    'pickup_index' => 0,
                    'dropoff_index' => 1,
                    'description' => 'Return: '.$sub->sub_order_no,
                    'weight_kg' => $sub->parcel_weight_grams ? round($sub->parcel_weight_grams / 1000, 3) : null,
                    'declared_value' => (float) $sub->items_total,
                ]],
            ]);
        } catch (\Throwable $e) {
            Log::error('Ecommerce return job failed', ['sub_order_id' => $sub->id, 'message' => $e->getMessage()]);
            $this->event($sub, 'return_job_failed', 'system', $e->getMessage());

            return;
        }

        DB::transaction(function () use ($sub, $job) {
            $locked = EcommerceSubOrder::query()->whereKey($sub->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== Status::DeliveryFailed || $locked->courier_return_order_id) {
                return;
            }
            $locked->update(['status' => Status::ReturningToSeller, 'courier_return_order_id' => $job->id]);
            $this->event($locked, 'returning_to_seller', 'system', null, ['courier_order_id' => $job->id]);
        });

        // The parcel is still in the failed job's driver's hands: give the return leg to them directly.
        if ($forward?->claimed_by_driver_id) {
            try {
                $driver = \App\Models\Admin\Driver::query()->find($forward->claimed_by_driver_id);
                if ($driver) {
                    app(\Modules\Courier\Services\CourierPoolService::class)->assign($job->fresh(), $driver, 'return_leg');
                }
            } catch (\Throwable $e) {
                Log::info('Return leg left in the pool', ['sub_order_id' => $sub->id, 'message' => $e->getMessage()]);
            }
        }

        $subId = $sub->id;
        DB::afterCommit(fn () => app(EcommerceOrderNotifier::class)->handle(EcommerceSubOrder::query()->find($subId), 'returning_to_seller'));
    }

    /**
     * An admin declares a parcel lost (the driver vanished, the job is stuck beyond repair). The platform is at fault, so the
     * customer is refunded in full and nothing is sent back; the seller's goods are not restocked (they are gone) and the
     * seller earns nothing for the share - compensation, if owed, is an admin adjustment. Any courier job still open is
     * withdrawn when Courier allows it. Applied once, under the share's lock.
     */
    public function markLost(int $subOrderId, string $reason): EcommerceSubOrder
    {
        $allowed = [Status::AwaitingCourier, Status::CourierAssigned, Status::OutForDelivery, Status::CourierUnavailable];

        $sub = DB::transaction(function () use ($subOrderId, $reason, $allowed) {
            $sub = EcommerceSubOrder::query()->whereKey($subOrderId)->lockForUpdate()->first();
            if (! $sub) {
                throw new \Modules\Ecommerce\Exceptions\EcommerceOrderException('not_found', 'Order not found.', 404);
            }
            if (! in_array($sub->status, $allowed, true)) {
                throw new \Modules\Ecommerce\Exceptions\EcommerceOrderException('invalid_state', 'Only a parcel that is with the courier can be marked lost.', 409);
            }

            $this->cancelOpenJob($sub, 'admin');
            $sub->fill([
                'status' => Status::DeliveryFailed,
                'delivered_at' => null,
                'delivery_failed_at' => now(),
                'delivery_failure_code' => self::LOST,
                'delivery_fault' => 'platform',
            ])->save();
            $this->event($sub, Status::DeliveryFailed->value, 'admin', mb_substr($reason, 0, 255), ['lost' => true]);
            $this->refundFailedDelivery($sub);

            $id = $sub->id;
            DB::afterCommit(fn () => app(EcommerceOrderNotifier::class)->handle(EcommerceSubOrder::query()->find($id), 'delivery_failed'));

            return $sub;
        });

        return $sub->fresh();
    }

    // -------------------------------------------------------------- housekeeping

    /** Withdraw the share's courier job if it can still be withdrawn (used when the share is cancelled). */
    public function cancelOpenJob(EcommerceSubOrder $sub, string $by = 'system'): void
    {
        if (! $sub->courier_order_id || ! self::enabled()) {
            return;
        }
        $job = CourierOrder::query()->find($sub->courier_order_id);
        if (! $job || CourierOrderStatus::from($job->status)->isTerminal()) {
            return;
        }
        try {
            app(\Modules\Courier\Services\CourierOrderService::class)->cancel($job, 'order_cancelled', $by);
        } catch (CourierException $e) {
            Log::warning('Could not withdraw the courier job', ['sub_order_id' => $sub->id, 'message' => $e->getMessage()]);
        }
    }

    /** Re-offer a share nobody collected: a new job leg at the same price. */
    public function retry(int $subOrderId): ?EcommerceSubOrder
    {
        $sub = EcommerceSubOrder::query()->find($subOrderId);
        if (! $sub || $sub->status !== Status::CourierUnavailable) {
            return $sub;
        }
        // The old job is dead (that is why the share is unavailable); drop the link so a new one can be made.
        EcommerceSubOrder::query()->whereKey($sub->id)->where('status', Status::CourierUnavailable->value)->update(['courier_order_id' => null]);

        return $this->handoff($subOrderId);
    }

    /** Repair sweep: hand over shares whose handoff failed, and mirror any job whose event never arrived. */
    public function sweep(): array
    {
        if (! self::enabled()) {
            return ['handed_off' => 0, 'synced' => 0];
        }

        $handedOff = 0;
        EcommerceSubOrder::query()->where('status', Status::Packed->value)->whereNull('courier_order_id')
            ->where('packed_at', '<=', now()->subMinutes(2))->orderBy('id')->limit(100)->pluck('id')
            ->each(function ($id) use (&$handedOff) {
                if ($this->handoff((int) $id)?->courier_order_id) {
                    $handedOff++;
                }
            });

        $synced = 0;
        EcommerceSubOrder::query()->whereIn('status', array_map(fn ($s) => $s->value, [Status::AwaitingCourier, Status::CourierAssigned, Status::OutForDelivery, Status::ReturningToSeller, Status::DeliveryFailed]))
            ->orderBy('id')->limit(200)->pluck('id')
            ->each(function ($id) use (&$synced) {
                $this->sync((string) $id);
                if (EcommerceSubOrder::query()->whereKey($id)->where('status', Status::DeliveryFailed->value)->whereNull('courier_return_order_id')->exists()) {
                    $this->startReturn((int) $id);
                }
                $synced++;
            });

        return ['handed_off' => $handedOff, 'synced' => $synced];
    }

    // ----------------------------------------------------------------- helpers

    /** @return array<int, int> */
    private function quantities(EcommerceSubOrder $sub): array
    {
        $out = [];
        foreach ($sub->items()->get() as $item) {
            if ($item->ecommerce_product_variant_id) {
                $out[$item->ecommerce_product_variant_id] = ($out[$item->ecommerce_product_variant_id] ?? 0) + $item->quantity;
            }
        }

        return $out;
    }

    private function event(EcommerceSubOrder $sub, string $type, string $actor, ?string $note = null, array $meta = []): void
    {
        EcommerceOrderEvent::query()->create([
            'ecommerce_order_id' => $sub->ecommerce_order_id,
            'ecommerce_sub_order_id' => $sub->id,
            'type' => $type,
            'actor' => $actor,
            'note' => $note ? mb_substr($note, 0, 255) : null,
            'meta' => $meta ?: null,
        ]);
    }
}
