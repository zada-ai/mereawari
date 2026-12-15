<?php

namespace Modules\Courier\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Courier\Enums\CourierDispatchMode;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Enums\CourierParcelStatus;
use Modules\Courier\Enums\CourierStopStatus;
use Modules\Courier\Enums\CourierStopType;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierParcel;
use Modules\Courier\Models\CourierStop;
use Modules\Courier\Support\CourierNotificationCopy;
use Modules\Courier\Support\SourceLink;

/**
 * @group Courier-Service-Return
 *
 * Brings parcels that could not be delivered back to the sender. When a job finishes with parcels that
 * were picked up but failed at a drop-off for a customer-side reason (recipient unavailable, refused,
 * wrong address), one RETURN JOB is made: its own job, linked to the original, assigned straight to the
 * driver who is holding the parcels. Its pickup stops are the failed drop-offs (already done: the driver
 * has the parcels) and its drop-offs are the original pickup addresses, handed over against a code.
 *
 * The sender pays a return fee: a percent of the original fare, scaled by the share of parcels that come
 * back, tax-free. The driver gets the fee minus the usual platform commission. Marketplace and
 * platform-funded jobs never get one (their own module handles returns).
 *
 * Made at most once automatically per job (`return_of_order_id`); courier:settle-pending retries a
 * missed one. A return that itself fails goes to the failed-job review queue.
 */
class CourierReturnService
{
    /** Failure reasons that are the customer's side of things, so the parcel goes back. "other" is left to a human. */
    public const RETURN_REASONS = ['recipient_unavailable', 'recipient_refused', 'wrong_address'];

    public const FEE_CASH = 'cash';
    public const FEE_PAID = 'paid';
    public const FEE_UNPAID = 'unpaid';
    public const FEE_WAIVED = 'waived';

    public function __construct(
        private readonly CourierSettingsService $settings,
        private readonly CourierQuoteService $quotes,
        private readonly CourierPaymentService $payments,
    ) {
    }

    public function enabled(): bool
    {
        return $this->settings->bool('courier_return_enabled', true);
    }

    /**
     * Parcels of this job that were picked up and then refused at their drop-off for a reason that sends them home.
     *
     * @return Collection<int, CourierParcel>
     */
    public function returnableParcels(CourierOrder $order, bool $anyReason = false): Collection
    {
        $stops = $order->stops()->get()->keyBy('id');

        return $order->parcels()->get()->filter(function (CourierParcel $p) use ($stops, $anyReason) {
            $pickup = $stops->get($p->pickup_stop_id);
            $dropoff = $stops->get($p->dropoff_stop_id);

            return $p->status === CourierParcelStatus::Failed->value
                && $pickup && $pickup->status === CourierStopStatus::Completed->value
                && $dropoff && $dropoff->status === CourierStopStatus::Failed->value
                && ($anyReason || in_array($dropoff->failure_reason_code, self::RETURN_REASONS, true));
        })->values();
    }

    /**
     * Will a drop-off that has just failed bring its parcels back? Decided at the moment of failure, before the job
     * has closed, so the customer gets one "coming back" message instead of a "failed" one followed by it.
     */
    public function willReturn(CourierOrder $order, CourierStop $failedDropoff): bool
    {
        if (! $this->enabled() || $order->isReturnJob() || $order->source_type !== null
            || $order->payment_method === CourierPaymentService::PLATFORM_FUNDED || ! $order->claimed_by_driver_id
            || ! in_array($failedDropoff->failure_reason_code, self::RETURN_REASONS, true)) {
            return false;
        }

        $pickedUp = $order->parcels()->where('dropoff_stop_id', $failedDropoff->id)->pluck('pickup_stop_id');

        return $pickedUp->isNotEmpty()
            && $order->stops()->whereIn('id', $pickedUp)->where('status', CourierStopStatus::Completed->value)->exists();
    }

    /** Whether this job may get an automatic return at all (before looking at its parcels). */
    public function mayReturn(CourierOrder $order): bool
    {
        return $this->enabled()
            && ! $order->isReturnJob()
            && $order->source_type === null
            && $order->payment_method !== CourierPaymentService::PLATFORM_FUNDED
            && $order->claimed_by_driver_id !== null
            && in_array($order->status, [CourierOrderStatus::Completed->value, CourierOrderStatus::Failed->value], true);
    }

    /**
     * Make the return job, once. Safe to call repeatedly and concurrently.
     *
     * @return CourierOrder|null the new return job, or null when there is nothing to do
     */
    public function createFor(CourierOrder $parent, bool $force = false): ?CourierOrder
    {
        return DB::transaction(function () use ($parent, $force) {
            $locked = CourierOrder::query()->whereKey($parent->id)->lockForUpdate()->first();

            if (! $locked || ! $this->mayReturn($locked)) {
                return null;
            }
            // Automatic: once ever, even if that return failed (an admin decides what happens next).
            if ($locked->returnJobs()->exists() && ! $force) {
                return null;
            }

            $parcels = $this->returnableParcels($locked);
            if ($parcels->isEmpty()) {
                return null;
            }

            return $this->build($locked, $parcels);
        });
    }

    /**
     * An admin starts a return by hand: for a failure the rules leave to a human (an "other" reason), or to try
     * again after a return that failed. Ignores the on/off setting. Parcels already on their way home or home
     * are left out; with nothing left to bring back it says so.
     *
     * @throws CourierException
     */
    public function startManually(CourierOrder $parent): CourierOrder
    {
        return DB::transaction(function () use ($parent) {
            $locked = CourierOrder::query()->whereKey($parent->id)->lockForUpdate()->first();

            if (! $locked || $locked->isReturnJob() || $locked->source_type !== null || ! $locked->claimed_by_driver_id
                || ! in_array($locked->status, [CourierOrderStatus::Completed->value, CourierOrderStatus::Failed->value], true)) {
                throw new CourierException('return_not_possible', 'A return cannot be started for this job.', 409);
            }

            $parcels = $this->manualCandidates($locked);
            if ($parcels->isEmpty()) {
                throw new CourierException('nothing_to_return', 'There is no undelivered parcel left to bring back.', 409);
            }

            return $this->build($locked, $parcels);
        });
    }

    /** Whether the "start a return" button should be offered for this job. */
    public function canStartManually(CourierOrder $parent): bool
    {
        return ! $parent->isReturnJob()
            && $parent->source_type === null
            && $parent->claimed_by_driver_id !== null
            && in_array($parent->status, [CourierOrderStatus::Completed->value, CourierOrderStatus::Failed->value], true)
            && $this->manualCandidates($parent)->isNotEmpty();
    }

    /** Refused-at-the-door parcels (any reason) that are not already on their way home or home. @return Collection<int, CourierParcel> */
    private function manualCandidates(CourierOrder $parent): Collection
    {
        $busy = CourierParcel::query()
            ->whereIn('return_of_parcel_id', $parent->parcels()->pluck('id'))
            ->whereHas('order', fn ($o) => $o->whereIn('status', [
                CourierOrderStatus::Assigned->value, CourierOrderStatus::InProgress->value, CourierOrderStatus::Completed->value,
            ]))
            ->pluck('return_of_parcel_id');

        return $this->returnableParcels($parent, anyReason: true)->reject(fn (CourierParcel $p) => $busy->contains($p->id))->values();
    }

    /**
     * Take the return fee off the sender. Only for a return job that has not collected it yet: a wallet fee is
     * refunded, an unpaid or cash-to-come fee is dropped. The driver is still paid (by the platform).
     *
     * @throws CourierException
     */
    public function waiveFee(CourierOrder $job): CourierOrder
    {
        return DB::transaction(function () use ($job) {
            $locked = CourierOrder::query()->whereKey($job->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isReturnJob() || $locked->return_fee_status === null) {
                throw new CourierException('not_a_return_job', 'This is not a return job.', 409);
            }
            if ($locked->return_fee_status === self::FEE_WAIVED) {
                return $locked; // already done
            }
            if ($locked->return_fee_status === self::FEE_CASH && $locked->status === CourierOrderStatus::Completed->value) {
                throw new CourierException('already_collected', 'The driver already collected this fee in cash.', 409);
            }

            // A prepaid wallet fee goes back to the sender.
            if ($locked->is_paid && $locked->payment_method === 'wallet') {
                $this->payments->refundWallet($locked);
            }

            // The fee is no longer the sender's, so the platform now stands behind the driver's pay.
            $locked->forceFill([
                'payment_method' => CourierPaymentService::PLATFORM_FUNDED,
                'return_fee_status' => self::FEE_WAIVED,
                'return_fee_due' => 0,
            ])->save();

            return $locked->fresh();
        });
    }

    /** What the sender pays to have these parcels brought back. */
    public function feeFor(CourierOrder $parent, int $returning): float
    {
        $total = max($parent->parcels()->count(), 1);
        $fare = max((float) $parent->total_price - (float) $parent->service_tax, 0);
        $fee = $fare * max($this->settings->float('courier_return_fee_percent', 50), 0) / 100 * min($returning / $total, 1);
        $fee = max($fee, $this->settings->float('courier_return_fee_min', 0));

        return round(max($fee, 0), 2);
    }

    /** The sender's wallet now covers a fee that was left unpaid when the return was made. */
    public function collectDueFee(CourierOrder $job): bool
    {
        return DB::transaction(function () use ($job) {
            $locked = CourierOrder::query()->whereKey($job->id)->lockForUpdate()->first();
            $due = round((float) ($locked->return_fee_due ?? 0), 2);

            if (! $locked || $locked->return_fee_status !== self::FEE_UNPAID || $due <= 0 || ! $locked->user_id) {
                return false;
            }

            $wallet = UserWallet::query()->firstOrCreate(['user_id' => $locked->user_id]);
            $wallet = UserWallet::query()->whereKey($wallet->getKey())->lockForUpdate()->first();
            if ($due > (float) $wallet->amount_balance) {
                return false;
            }

            $wallet->amount_balance = round((float) $wallet->amount_balance - $due, 2);
            $wallet->amount_spent = round((float) $wallet->amount_spent + $due, 2);
            $wallet->save();

            UserWalletHistory::query()->create([
                'user_id' => $locked->user_id,
                'amount' => $due,
                'transaction_id' => $locked->id,
                'remarks' => WalletRemarks::COURIER_RETURN_FEE,
                'is_credit' => false,
            ]);

            $locked->forceFill(['return_fee_status' => self::FEE_PAID, 'return_fee_due' => 0])->save();

            return true;
        });
    }

    /** A return job finished: the parcels it carried are back with the sender. Called when the job closes. */
    public function markReturned(CourierOrder $job): void
    {
        if (! $job->isReturnJob()) {
            return;
        }

        $delivered = $job->parcels()->where('status', CourierParcelStatus::Delivered->value)->whereNotNull('return_of_parcel_id')->pluck('return_of_parcel_id');
        if ($delivered->isNotEmpty()) {
            CourierParcel::query()->whereIn('id', $delivered)->update(['status' => CourierParcelStatus::Returned->value]);

            if ($parent = $job->returnOf) {
                app(CourierCustomerNotificationService::class)->notify($parent, CourierNotificationCopy::RETURNED, 'returned_'.$job->id);
            }
        }
    }

    /** Safety net: jobs that finished with returnable parcels but never got a return job (an error right after they closed). */
    public function createPending(int $limit = 100): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $made = 0;
        $candidates = CourierOrder::query()
            ->whereNull('return_of_order_id')
            ->whereNull('source_type')
            ->whereIn('status', [CourierOrderStatus::Completed->value, CourierOrderStatus::Failed->value])
            ->whereNotNull('claimed_by_driver_id')
            ->where('payment_method', '!=', CourierPaymentService::PLATFORM_FUNDED)
            ->where('updated_at', '>=', now()->subDays(7))
            ->whereDoesntHave('returnJobs')
            ->whereHas('stops', fn ($s) => $s->where('type', CourierStopType::Dropoff->value)
                ->where('status', CourierStopStatus::Failed->value)
                ->whereIn('failure_reason_code', self::RETURN_REASONS))
            ->limit($limit)->get();

        foreach ($candidates as $order) {
            try {
                if ($this->createFor($order)) {
                    $made++;
                }
            } catch (\Throwable $e) {
                Log::error('Courier return job could not be created', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }

        return $made;
    }

    // ---- internals -------------------------------------------------------------------------

    /** @param Collection<int, CourierParcel> $parcels */
    private function build(CourierOrder $parent, Collection $parcels): CourierOrder
    {
        $stops = $parent->stops()->get()->keyBy('id');
        $driverId = (int) $parent->claimed_by_driver_id;

        $fee = $this->feeFor($parent, $parcels->count());
        $commission = $this->commissionPercent($parent);
        $platform = round($fee * $commission / 100, 2);
        [$method, $feeStatus] = $this->paymentFor($parent, $fee);

        $first = $stops->get($parcels->first()->dropoff_stop_id);
        $job = CourierOrder::query()->create([
            'user_id' => $parent->user_id,
            'zone_id' => $parent->zone_id,
            'vehicle_type_id' => $parent->vehicle_type_id,
            'order_no' => $this->nextOrderNo(),
            'status' => CourierOrderStatus::Assigned->value,
            'channel' => $parent->channel,
            'dispatch_mode' => CourierDispatchMode::Assigned->value,
            'service_level' => 'standard',
            'claimed_by_driver_id' => $driverId,
            'claimed_at' => now(),
            'pickup_lat' => $first?->latitude,
            'pickup_lng' => $first?->longitude,
            'distance_km' => 0,
            'base_fare' => $fee,
            'total_price' => $fee,
            'driver_amount' => round($fee - $platform, 2),
            'platform_amount' => $platform,
            'payment_method' => $method,
            'payer' => 'sender',
            'return_of_order_id' => $parent->id,
            'return_fee_status' => $feeStatus,
            'return_fee_due' => $feeStatus === self::FEE_UNPAID ? $fee : 0,
            // The sender hands over against their code, and the driver photographs the handover.
            'pod_requirements' => ['photo' => true, 'otp' => true, 'signature' => false],
            'notes' => 'Return of '.$parent->order_no,
        ]);

        // One (already done) pickup per failed drop-off the parcels are coming back from; one drop-off per
        // original pickup address they are going back to. Pickups first, so the sequence reads as a route.
        $pickupStops = [];
        $dropoffStops = [];
        $sequence = 0;

        foreach ($parcels->pluck('dropoff_stop_id')->unique() as $failedId) {
            $from = $stops->get($failedId);
            $pickupStops[$failedId] = CourierStop::query()->create([
                'courier_order_id' => $job->id,
                'type' => CourierStopType::Pickup->value,
                'sequence' => ++$sequence,
                'address' => $from->address,
                'latitude' => $from->latitude,
                'longitude' => $from->longitude,
                'contact_name' => $from->contact_name,
                'contact_mobile' => $from->contact_mobile,
                'status' => CourierStopStatus::Completed->value,
                'arrived_at' => now(),
                'completed_at' => now(),
                'arrival_verified' => true,
                'cod_amount' => 0,
            ]);
        }

        foreach ($parcels->pluck('pickup_stop_id')->unique() as $homeId) {
            $home = $stops->get($homeId);
            $dropoffStops[$homeId] = CourierStop::query()->create([
                'courier_order_id' => $job->id,
                'type' => CourierStopType::Dropoff->value,
                'sequence' => ++$sequence,
                'address' => $home->address,
                'latitude' => $home->latitude,
                'longitude' => $home->longitude,
                'contact_name' => $home->contact_name,
                'contact_mobile' => $home->contact_mobile,
                'instructions' => $home->instructions,
                'status' => CourierStopStatus::Pending->value,
                'otp' => (string) random_int(1000, 9999),
                'cod_amount' => 0,
            ]);
        }

        foreach ($parcels as $p) {
            CourierParcel::query()->create([
                'courier_order_id' => $job->id,
                'pickup_stop_id' => $pickupStops[$p->dropoff_stop_id]->id,
                'dropoff_stop_id' => $dropoffStops[$p->pickup_stop_id]->id,
                'size_tier_id' => $p->size_tier_id,
                'category_id' => $p->category_id,
                'return_of_parcel_id' => $p->id,
                'description' => $p->description,
                'weight_kg' => $p->weight_kg,
                'length_cm' => $p->length_cm,
                'width_cm' => $p->width_cm,
                'height_cm' => $p->height_cm,
                'declared_value' => $p->declared_value,
                'is_fragile' => $p->is_fragile,
                'photo' => $p->photo,
                'status' => CourierParcelStatus::PickedUp->value,
            ]);
        }

        // Wallet: the fee is debited now. A wallet that cannot cover it does not strand the parcel: the job
        // still goes ahead, paid for by the platform, and the fee stays owed (see collectDueFee).
        if ($method === 'wallet') {
            $this->payments->chargeWallet($job);
        }

        SourceLink::changed((string) $job->id);

        $notices = app(CourierCustomerNotificationService::class);
        $notices->notify($parent, CourierNotificationCopy::RETURN_STARTED, 'return_started_'.$job->id, [
            '{fee}' => $notices->money((float) $job->total_price, $parent->zone_id),
            '{driver}' => $this->firstName((string) ($parent->driver?->name ?? '')),
        ]);

        return $job->fresh(['stops', 'parcels']);
    }

    /**
     * How the return fee is paid.
     *
     * @return array{0: string, 1: string} [payment_method, return_fee_status]
     */
    private function paymentFor(CourierOrder $parent, float $fee): array
    {
        if ($fee <= 0) {
            return [CourierPaymentService::PLATFORM_FUNDED, self::FEE_WAIVED];
        }
        if (! in_array($parent->payment_method, ['wallet', 'online'], true) || ! $parent->user_id) {
            return ['cash', self::FEE_CASH]; // the driver collects it at the handover
        }

        $balance = (float) UserWallet::query()->where('user_id', $parent->user_id)->value('amount_balance');

        if ($balance + 0.00001 >= $fee) {
            return ['wallet', self::FEE_PAID];
        }

        // Someone who paid online may never have used the wallet: the driver collects the fee in cash instead of the
        // fee being left owed. A wallet customer whose balance is short is the one who stays owed.
        return $parent->payment_method === CourierPaymentService::ONLINE
            ? ['cash', self::FEE_CASH]
            : [CourierPaymentService::PLATFORM_FUNDED, self::FEE_UNPAID];
    }

    private function commissionPercent(CourierOrder $parent): float
    {
        try {
            return (float) $this->quotes->resolveRule($parent->zone_id, null, 'standard')->platform_commission_percent;
        } catch (CourierException) {
            return 0.0;
        }
    }

    private function firstName(string $name): string
    {
        $name = trim($name);

        return $name !== '' ? explode(' ', $name)[0] : 'Your driver';
    }

    private function nextOrderNo(): string
    {
        do {
            $no = 'CR'.now()->format('ymd').strtoupper(Str::random(5));
        } while (CourierOrder::query()->where('order_no', $no)->exists());

        return $no;
    }
}
