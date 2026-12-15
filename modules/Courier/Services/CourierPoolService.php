<?php

namespace Modules\Courier\Services;

use Modules\Courier\Support\CourierNotificationCopy;
use Modules\Courier\Support\SourceLink;
use App\Models\Admin\Driver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Courier\Enums\CourierClaimAction;
use Modules\Courier\Enums\CourierDispatchMode;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Enums\CourierStopStatus;
use Modules\Courier\Enums\CourierStopType;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierClaimHistory;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPoolSkip;

/**
 * @group Courier-Service-Pool
 *
 * Publishes jobs to the driver pool and handles claim / release / skip / expiry.
 */
class CourierPoolService
{
    public function __construct(
        private readonly CourierSettingsService $settings,
        private readonly CourierDriverEligibilityService $eligibility,
        private readonly CourierQuoteService $geo,
        private readonly CourierPaymentService $payments,
        private readonly CourierCodLedgerService $cod,
        private readonly CourierDriverNudgeService $nudges,
    ) {
    }

    /** Make a placed job visible to nearby drivers. */
    public function publish(CourierOrder $order): CourierOrder
    {
        $pickup = $order->stops()->where('type', CourierStopType::Pickup->value)->orderBy('sequence')->first();

        $radius = min($this->settings->poolRadiusKm(), $this->settings->poolMaxRadiusKm());

        $order->forceFill([
            'status' => CourierOrderStatus::Pooled->value,
            'dispatch_mode' => CourierDispatchMode::Pool->value,
            'claimed_by_driver_id' => null,
            'claimed_at' => null,
            'pickup_lat' => $pickup?->latitude,
            'pickup_lng' => $pickup?->longitude,
            'pool_radius_km' => $radius,
            // A job created for another module may choose how long it is offered.
            'pool_expires_at' => now()->addMinutes((int) ($order->pool_window_minutes ?: $this->settings->poolExpiryMinutes())),
            'pool_widen_at' => $this->nextWidenAt($radius),
        ])->save();

        $this->nudgeAfterCommit($order);
        SourceLink::changed((string) $order->id);

        return $order;
    }

    /** Publish scheduled jobs whose time has come (called by courier:publish-scheduled). */
    public function publishDueScheduled(int $leadMinutes = 60): int
    {
        $due = CourierOrder::query()
            ->where('status', CourierOrderStatus::Placed->value)
            ->where('dispatch_mode', CourierDispatchMode::Pool->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now()->addMinutes($leadMinutes))
            ->get();

        $due->each(fn (CourierOrder $o) => $this->publish($o));

        return $due->count();
    }

    /**
     * Claimable jobs near the driver, nearest first. Distance is computed in PHP after a
     * bounding-box SQL prefilter, which keeps this portable and avoids trig in SQL.
     *
     * @return Collection<int, CourierOrder> each with a transient `pickup_distance_km` attribute
     */
    public function poolFor(Driver $driver, float $lat, float $lng, int $limit = 50): Collection
    {
        if (! $this->eligibility->isDriverEligible($driver)) {
            return collect();
        }

        $maxRadius = $this->settings->poolMaxRadiusKm();
        $latDelta = $maxRadius / 111.0;
        $lngDelta = $maxRadius / (111.0 * max(cos(deg2rad($lat)), 0.01));
        $vehicleTypeId = (string) $driver->vehicle_type;

        return CourierOrder::query()
            ->where('status', CourierOrderStatus::Pooled->value)
            ->whereNull('claimed_by_driver_id')
            ->where(fn ($q) => $q->whereNull('pool_expires_at')->orWhere('pool_expires_at', '>', now()))
            ->whereBetween('pickup_lat', [$lat - $latDelta, $lat + $latDelta])
            ->whereBetween('pickup_lng', [$lng - $lngDelta, $lng + $lngDelta])
            ->where(fn ($q) => $q->whereNull('vehicle_type_id')->orWhere('vehicle_type_id', $vehicleTypeId))
            ->whereNotIn('id', CourierPoolSkip::query()->where('driver_id', $driver->id)->select('courier_order_id'))
            ->with(['stops', 'parcels'])
            ->limit(200)
            ->get()
            ->each(fn (CourierOrder $o) => $o->setAttribute(
                'pickup_distance_km',
                round($this->geo->haversineKm($lat, $lng, (float) $o->pickup_lat, (float) $o->pickup_lng), 2)
            ))
            ->filter(fn (CourierOrder $o) => $o->pickup_distance_km <= (float) ($o->pool_radius_km ?? $maxRadius))
            ->sortBy('pickup_distance_km')
            ->take($limit)
            ->values();
    }

    /**
     * Atomically claim a pooled job. The conditional UPDATE is the lock: only one concurrent
     * caller can match (status = pooled AND claimed_by IS NULL), so there is exactly one winner.
     *
     * @throws CourierException
     */
    public function claim(Driver $driver, string $orderId): CourierOrder
    {
        if (! $this->eligibility->isDriverEligible($driver)) {
            throw CourierException::notEligible();
        }

        return DB::transaction(function () use ($driver, $orderId) {
            // Serialise this driver's claims so the cap check cannot be raced past.
            Driver::query()->whereKey($driver->id)->lockForUpdate()->first();

            if ($this->eligibility->hasPassengerOnBoard($driver)) {
                throw CourierException::taxiTripInProgress();
            }

            if (! $this->eligibility->hasCapacity($driver)) {
                throw CourierException::jobCapReached($this->settings->maxActiveJobsPerDriver());
            }

            $this->assertMayHandleCash($driver, CourierOrder::query()->find($orderId));

            $won = CourierOrder::query()
                ->whereKey($orderId)
                ->where('status', CourierOrderStatus::Pooled->value)
                ->whereNull('claimed_by_driver_id')
                ->where(fn ($q) => $q->whereNull('pool_expires_at')->orWhere('pool_expires_at', '>', now()))
                ->update([
                    'status' => CourierOrderStatus::Assigned->value,
                    'claimed_by_driver_id' => $driver->id,
                    'claimed_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($won !== 1) {
                throw CourierException::alreadyClaimed();
            }

            $this->log($orderId, $driver->id, CourierClaimAction::Claimed);
            SourceLink::changed($orderId);
            app(CourierCustomerNotificationService::class)->notify(CourierOrder::query()->findOrFail($orderId), CourierNotificationCopy::DRIVER_ASSIGNED, 'driver_assigned_'.$driver->id);

            return CourierOrder::query()->with(['stops', 'parcels'])->findOrFail($orderId);
        });
    }

    /** Dispatcher assigns a job straight to a driver (dispatch_mode = assigned). */
    public function assign(CourierOrder $order, Driver $driver, string $reason = 'dispatcher'): CourierOrder
    {
        if (! $this->eligibility->isDriverEligible($driver)) {
            throw CourierException::notEligible();
        }

        $this->assertMayHandleCash($driver, $order);

        return DB::transaction(function () use ($order, $driver, $reason) {
            $won = CourierOrder::query()
                ->whereKey($order->id)
                ->whereIn('status', [CourierOrderStatus::Placed->value, CourierOrderStatus::Pooled->value])
                ->update([
                    'status' => CourierOrderStatus::Assigned->value,
                    'claimed_by_driver_id' => $driver->id,
                    'claimed_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($won !== 1) {
                throw new CourierException('not_assignable', 'This job can no longer be assigned.', 409);
            }

            $this->log($order->id, $driver->id, CourierClaimAction::Reassigned, $reason);
            SourceLink::changed((string) $order->id);
            app(CourierCustomerNotificationService::class)->notify($order, CourierNotificationCopy::DRIVER_ASSIGNED, 'driver_assigned_'.$driver->id);

            return $order->fresh(['stops', 'parcels']);
        });
    }

    /**
     * Hand a claimed job back to the pool. Only before any stop has been completed.
     * A penalty is recorded when released outside the free window (charging is Phase 4).
     */
    public function release(Driver $driver, string $orderId, ?string $reason = null): CourierOrder
    {
        return DB::transaction(function () use ($driver, $orderId, $reason) {
            $order = CourierOrder::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

            if ((int) $order->claimed_by_driver_id !== (int) $driver->id || $order->status !== CourierOrderStatus::Assigned->value) {
                throw new CourierException('not_releasable', 'This job cannot be released.', 409);
            }
            // The parcels are already with this driver: a return job is theirs to finish.
            if ($order->isReturnJob()) {
                throw new CourierException('return_job', 'You are carrying these parcels back to the sender, so this job cannot be released.', 409);
            }

            if ($order->stops()->where('status', CourierStopStatus::Completed->value)->exists()) {
                throw new CourierException('already_started', 'You have already completed a stop on this job.', 409);
            }

            $freeWindow = $this->settings->int('courier_release_free_window_minutes', 5);
            $penalty = $order->claimed_at && $order->claimed_at->lt(now()->subMinutes($freeWindow))
                ? $this->settings->float('courier_release_penalty_amount', 0)
                : 0.0;

            $order->stops()->update(['arrived_at' => null, 'status' => CourierStopStatus::Pending->value, 'driver_sequence' => null]);
            $entry = $this->log($order->id, $driver->id, CourierClaimAction::Released, $reason, $penalty);

            // A late release costs the driver: add it to what they owe (settled like any cash owed).
            $this->cod->postPenalty($driver->id, $penalty, 'courier_penalty:'.$entry->id, $order->id, 'courier_release_penalty');

            return $this->publish($order);
        });
    }

    /**
     * Dispatcher takes a job back from its driver and re-pools it. No penalty: the driver
     * did not choose to leave. Only before any stop has been completed.
     */
    public function unassign(CourierOrder $order, string $reason = 'dispatcher'): CourierOrder
    {
        return DB::transaction(function () use ($order, $reason) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CourierOrderStatus::Assigned->value && $locked->status !== CourierOrderStatus::InProgress->value) {
                throw new CourierException('not_unassignable', 'This job has no driver to remove.', 409);
            }
            if ($locked->stops()->where('status', CourierStopStatus::Completed->value)->exists()) {
                throw new CourierException('already_started', 'A stop is already completed, so the driver cannot be removed.', 409);
            }

            $this->log($locked->id, $locked->claimed_by_driver_id, CourierClaimAction::Reassigned, $reason);
            $locked->stops()->update(['arrived_at' => null, 'status' => CourierStopStatus::Pending->value, 'driver_sequence' => null]);

            return $this->publish($locked);
        });
    }

    /** Hide a pool job from this driver's list. */
    public function skip(Driver $driver, string $orderId): void
    {
        CourierPoolSkip::query()->firstOrCreate(
            ['courier_order_id' => $orderId, 'driver_id' => $driver->id],
            ['created_at' => now()]
        );
    }

    /**
     * A push must never fail a booking or a widening, and must only go out for work that was
     * actually saved, so it runs after commit and swallows its own errors.
     */
    private function nudgeAfterCommit(CourierOrder $order): void
    {
        DB::afterCommit(function () use ($order) {
            try {
                $this->nudges->nudge($order->fresh());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Courier nudge error', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        });
    }

    /** When the next widening is due, or null if already at the maximum radius / widening is off. */
    private function nextWidenAt(float $radius): ?\Illuminate\Support\Carbon
    {
        return ($this->settings->poolRadiusStepKm() > 0 && $radius < $this->settings->poolMaxRadiusKm())
            ? now()->addMinutes($this->settings->poolWidenAfterMinutes())
            : null;
    }

    /**
     * Reach further for unclaimed jobs: every few minutes add a step to the radius (up to the
     * maximum) so a job nobody nearby wants is shown to drivers further out before it expires.
     *
     * @return int how many jobs were widened
     */
    public function widenStale(): int
    {
        $step = $this->settings->poolRadiusStepKm();
        $max = $this->settings->poolMaxRadiusKm();
        if ($step <= 0) {
            return 0;
        }

        $due = CourierOrder::query()
            ->where('status', CourierOrderStatus::Pooled->value)
            ->whereNull('claimed_by_driver_id')
            ->whereNotNull('pool_widen_at')
            ->where('pool_widen_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('pool_expires_at')->orWhere('pool_expires_at', '>', now()))
            ->get();

        $widened = 0;
        foreach ($due as $order) {
            $radius = min((float) $order->pool_radius_km + $step, $max);

            // The guard repeats the conditions so a claim that lands mid-loop is never overwritten.
            $changed = CourierOrder::query()
                ->whereKey($order->id)
                ->where('status', CourierOrderStatus::Pooled->value)
                ->whereNull('claimed_by_driver_id')
                ->update([
                    'pool_radius_km' => $radius,
                    'pool_widen_at' => $this->nextWidenAt($radius),
                    'updated_at' => now(),
                ]);

            $widened += $changed;
            if ($changed) {
                $this->nudgeAfterCommit($order);
            }
        }

        return $widened;
    }

    /** Expire pool jobs nobody claimed in time. Returns how many were expired. */
    public function expireStale(): int
    {
        $stale = CourierOrder::query()
            ->where('status', CourierOrderStatus::Pooled->value)
            ->whereNull('claimed_by_driver_id')
            ->whereNotNull('pool_expires_at')
            ->where('pool_expires_at', '<=', now())
            ->get();

        foreach ($stale as $order) {
            $expired = CourierOrder::query()
                ->whereKey($order->id)
                ->where('status', CourierOrderStatus::Pooled->value)
                ->whereNull('claimed_by_driver_id')
                ->update(['status' => CourierOrderStatus::Expired->value, 'updated_at' => now()]);

            if ($expired === 1) {
                $this->log($order->id, null, CourierClaimAction::Expired);
                SourceLink::changed((string) $order->id);
                // Nobody took the job, so the customer gets their wallet payment back.
                $this->payments->refundWallet($order);
                app(CourierPromoService::class)->release($order);
                app(CourierCustomerNotificationService::class)->notify($order, CourierNotificationCopy::NO_DRIVER);
            }
        }

        return $stale->count();
    }

    /** Cash-handling jobs need a driver who is not blocked for owing too much cash. */
    private function assertMayHandleCash(Driver $driver, ?CourierOrder $order): void
    {
        if ($order && $this->cod->involvesCash($order) && $this->cod->status($driver->id)['blocked']) {
            throw CourierException::codBlocked();
        }
    }

    private function log(string $orderId, ?int $driverId, CourierClaimAction $action, ?string $reason = null, float $penalty = 0): CourierClaimHistory
    {
        return CourierClaimHistory::query()->create([
            'courier_order_id' => $orderId,
            'driver_id' => $driverId,
            'action' => $action->value,
            'reason' => $reason,
            'penalty_amount' => $penalty,
            'created_at' => now(),
        ]);
    }
}
