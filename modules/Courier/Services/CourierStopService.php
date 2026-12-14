<?php

namespace Modules\Courier\Services;

use Modules\Courier\Support\CourierNotificationCopy;
use Modules\Courier\Support\SourceLink;
use App\Models\Admin\Driver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Enums\CourierParcelStatus;
use Modules\Courier\Enums\CourierProofType;
use Modules\Courier\Enums\CourierStopStatus;
use Modules\Courier\Enums\CourierStopType;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierParcel;
use Modules\Courier\Models\CourierStop;
use Modules\Courier\Models\CourierStopProof;

/**
 * @group Courier-Service-Stop
 *
 * Driver progress through a job's stops: arrive, complete (with proof), fail,
 * driver-chosen ordering, and a suggested next stop.
 */
class CourierStopService
{
    public function __construct(
        private readonly CourierQuoteService $geo,
        private readonly CourierEarningsService $earnings,
        private readonly CourierCodPayoutService $payouts,
        private readonly CourierPartialRefundService $partialRefunds,
        private readonly CourierArrivalVerifier $arrivals,
        private readonly CourierSettingsService $settings,
    ) {
    }

    /**
     * "I've arrived". The phone's position is checked against the stop (see CourierArrivalVerifier).
     *
     * By default (soft) the arrival is always accepted, so a bad GPS fix can never stop a real
     * delivery, but it is recorded as verified or not, and fees that depend on turning up need a
     * verified one. In strict mode an arrival that is not at the stop is refused instead.
     *
     * Repeating the tap is harmless, and is how a driver whose first attempt was unverified fixes it:
     * tapping again from closer upgrades it. A verified arrival is never downgraded.
     */
    public function arrive(
        Driver $driver,
        int $stopId,
        ?float $lat = null,
        ?float $lng = null,
        ?float $accuracyM = null,
        bool $mocked = false,
    ): CourierStop {
        return DB::transaction(function () use ($driver, $stopId, $lat, $lng, $accuracyM, $mocked) {
            [$order, $stop] = $this->lockStop($driver, $stopId);

            $check = $this->arrivals->verify($stop, $lat, $lng, $accuracyM, $mocked);
            $record = [
                'arrived_lat' => $lat,
                'arrived_lng' => $lng,
                'arrival_distance_m' => $check['distance_m'],
                'arrival_verified' => $check['verified'],
                'arrival_check' => $check['check'],
            ];

            // A repeat (a lost reply, a flaky network, an offline queue replaying) changes nothing,
            // except that a better position may upgrade an arrival that could not be verified.
            if ($stop->status === CourierStopStatus::Arrived->value) {
                if (! $stop->arrival_verified && $check['verified']) {
                    $stop->update($record);
                }

                return $stop->fresh();
            }

            if ($stop->status !== CourierStopStatus::Pending->value) {
                throw new CourierException('invalid_stop_state', 'This stop was already handled.', 409);
            }
            $this->assertReachable($stop);

            if (! $check['verified'] && $this->settings->arrivalIsStrict()) {
                throw $this->notAtStop($check);
            }

            $stop->update($record + ['status' => CourierStopStatus::Arrived->value, 'arrived_at' => now()]);

            if ($order->status === CourierOrderStatus::Assigned->value) {
                $order->update(['status' => CourierOrderStatus::InProgress->value]);
            }

            return $stop->fresh();
        });
    }

    /** @param  array{verified: bool, distance_m: ?int, check: ?string}  $check */
    private function notAtStop(array $check): CourierException
    {
        return match ($check['check']) {
            'no_location' => new CourierException('location_required', 'Turn on location so we can confirm you have arrived.', 422),
            'mocked' => new CourierException('mock_location', 'A fake location cannot be used to confirm arrival.', 422),
            'inaccurate' => new CourierException('location_inaccurate', 'Your GPS signal is too weak to confirm arrival. Move to an open area and try again.', 422),
            default => new CourierException('too_far_from_stop', "You are {$check['distance_m']} m from this stop. Move closer to arrive.", 422),
        };
    }

    /**
     * @param  list<array{type: string, file_path?: ?string, value?: ?string, latitude?: ?float, longitude?: ?float}>  $proofs
     */
    public function complete(Driver $driver, int $stopId, array $proofs = []): CourierStop
    {
        return DB::transaction(function () use ($driver, $stopId, $proofs) {
            [$order, $stop] = $this->lockStop($driver, $stopId, allowFinished: true);

            if ($stop->status === CourierStopStatus::Completed->value) {
                return $stop->load('proofs'); // already done: no second proof, no second payout
            }
            $this->assertJobActive($order); // anything new still needs a live job

            if ($stop->status !== CourierStopStatus::Arrived->value) {
                throw new CourierException('not_arrived', 'Mark arrival at the stop before completing it.', 409);
            }
            $this->assertReachable($stop);

            // A pickup normally needs no proof. A job made for another module can ask for a handover code
            // (marketplace: the seller shows it, the driver enters it) by saying so on that stop itself.
            if ($stop->type === CourierStopType::Dropoff->value
                || ($stop->type === CourierStopType::Pickup->value && ! empty($stop->pod_requirements['otp']) && $stop->otp)) {
                $this->assertProof($stop, $proofs);
            }

            foreach ($proofs as $proof) {
                CourierStopProof::query()->create([
                    'courier_stop_id' => $stop->id,
                    'driver_id' => $driver->id,
                    'type' => $proof['type'],
                    'file_path' => $proof['file_path'] ?? null,
                    'value' => $proof['value'] ?? null,
                    'verified' => $proof['type'] === CourierProofType::Otp->value,
                    'captured_lat' => $proof['latitude'] ?? null,
                    'captured_lng' => $proof['longitude'] ?? null,
                    'captured_at' => now(),
                ]);
            }

            $stop->update(['status' => CourierStopStatus::Completed->value, 'completed_at' => now()]);

            $column = $stop->type === CourierStopType::Pickup->value ? 'pickup_stop_id' : 'dropoff_stop_id';
            $next = $stop->type === CourierStopType::Pickup->value ? CourierParcelStatus::PickedUp : CourierParcelStatus::Delivered;
            CourierParcel::query()->where($column, $stop->id)
                ->where('status', '!=', CourierParcelStatus::Failed->value)
                ->update(['status' => $next->value]);

            // Told after the stop is safely recorded. A return job's own hand-back is reported when it closes.
            $notices = app(CourierCustomerNotificationService::class);
            if (! $order->isReturnJob()) {
                $notices->notify($order, $stop->type === CourierStopType::Pickup->value ? CourierNotificationCopy::PICKED_UP : CourierNotificationCopy::DELIVERED,
                    $stop->type === CourierStopType::Pickup->value ? 'picked_up' : 'delivered_'.$stop->id);
            }

            $this->finaliseIfDone($order);
            SourceLink::changed((string) $order->id);

            return $stop->fresh(['proofs']);
        });
    }

    /**
     * A failed pickup also fails every drop-off whose parcels were never collected.
     */
    public function fail(Driver $driver, int $stopId, string $reasonCode, ?string $note = null): CourierStop
    {
        return DB::transaction(function () use ($driver, $stopId, $reasonCode, $note) {
            [$order, $stop] = $this->lockStop($driver, $stopId, allowFinished: true);

            if ($stop->status === CourierStopStatus::Failed->value) {
                return $stop;
            }
            $this->assertJobActive($order);

            if ($stop->status === CourierStopStatus::Completed->value) {
                throw new CourierException('invalid_stop_state', 'This stop was already handled.', 409);
            }

            app(CourierCancellationReasonService::class)->assertDriverReason($reasonCode, $note, $stop->type);

            $this->markFailed($stop, $reasonCode, $note);

            if ($stop->type === CourierStopType::Pickup->value) {
                $parcels = CourierParcel::query()->where('pickup_stop_id', $stop->id)->get();
                CourierParcel::query()->whereIn('id', $parcels->pluck('id'))->update(['status' => CourierParcelStatus::Failed->value]);

                foreach ($parcels->pluck('dropoff_stop_id')->unique() as $dropoffId) {
                    $stillDeliverable = CourierParcel::query()
                        ->where('dropoff_stop_id', $dropoffId)
                        ->where('status', '!=', CourierParcelStatus::Failed->value)
                        ->exists();

                    if (! $stillDeliverable) {
                        $dropoff = CourierStop::query()->find($dropoffId);
                        if ($dropoff && $dropoff->status === CourierStopStatus::Pending->value) {
                            $this->markFailed($dropoff, 'pickup_failed', null);
                        }
                    }
                }
            } else {
                CourierParcel::query()->where('dropoff_stop_id', $stop->id)
                    ->where('status', '!=', CourierParcelStatus::Delivered->value)
                    ->update(['status' => CourierParcelStatus::Failed->value]);
            }

            $notices = app(CourierCustomerNotificationService::class);
            if ($order->isReturnJob()) {
                // The parcel could not be handed back to the sender: tell the customer, under the job they know.
                if ($stop->type === CourierStopType::Dropoff->value && ($parent = $order->returnOf)) {
                    $notices->notify($parent, CourierNotificationCopy::RETURN_FAILED, 'return_failed_'.$order->id);
                }
            } elseif ($stop->type === CourierStopType::Pickup->value) {
                $notices->notify($order, CourierNotificationCopy::PICKUP_FAILED, 'pickup_failed_'.$stop->id);
            } elseif (! app(CourierReturnService::class)->willReturn($order, $stop)) {
                // (When the parcel is coming back, the "coming back" message says it all.)
                $notices->notify($order, CourierNotificationCopy::DELIVERY_FAILED, 'delivery_failed_'.$stop->id);
            }

            $this->finaliseIfDone($order);
            SourceLink::changed((string) $order->id);

            return $stop->fresh();
        });
    }

    /**
     * Driver's own stop order. Must cover every unfinished stop, and each parcel's pickup
     * must come before its drop-off.
     *
     * @param  list<int>  $orderedStopIds
     */
    public function setDriverSequence(Driver $driver, string $orderId, array $orderedStopIds): CourierOrder
    {
        return DB::transaction(function () use ($driver, $orderId, $orderedStopIds) {
            $order = $this->lockOrder($driver, $orderId);
            $open = $order->stops()->whereIn('status', [CourierStopStatus::Pending->value, CourierStopStatus::Arrived->value])->pluck('id')->all();

            $given = array_map('intval', $orderedStopIds);
            sort($open);
            $sorted = $given;
            sort($sorted);
            if ($sorted !== $open || count(array_unique($given)) !== count($given)) {
                throw new CourierException('invalid_sequence', 'The order must include every remaining stop exactly once.');
            }

            $position = array_flip($given);
            foreach ($order->parcels()->where('status', CourierParcelStatus::Pending->value)->get() as $parcel) {
                if (isset($position[$parcel->pickup_stop_id], $position[$parcel->dropoff_stop_id])
                    && $position[$parcel->pickup_stop_id] > $position[$parcel->dropoff_stop_id]) {
                    throw new CourierException('pickup_after_dropoff', 'A parcel cannot be delivered before it is picked up.');
                }
            }

            foreach ($given as $i => $id) {
                CourierStop::query()->whereKey($id)->update(['driver_sequence' => $i + 1]);
            }

            return $order->fresh(['stops', 'parcels']);
        });
    }

    /**
     * Nearest stop that can be worked right now (drop-offs only once their parcels are picked up).
     */
    public function suggestNextStop(CourierOrder $order, float $lat, float $lng): ?CourierStop
    {
        return $order->stops()->get()
            ->filter(fn (CourierStop $s) => in_array($s->status, [CourierStopStatus::Pending->value, CourierStopStatus::Arrived->value], true))
            ->filter(fn (CourierStop $s) => $this->isReachable($s))
            ->sortBy(fn (CourierStop $s) => $this->geo->haversineKm($lat, $lng, (float) $s->latitude, (float) $s->longitude))
            ->first();
    }

    // ---- internals -------------------------------------------------------------------------

    private function isReachable(CourierStop $stop): bool
    {
        if ($stop->type === CourierStopType::Pickup->value) {
            return true;
        }

        return ! CourierParcel::query()
            ->where('dropoff_stop_id', $stop->id)
            ->where('status', CourierParcelStatus::Pending->value)
            ->exists();
    }

    private function assertReachable(CourierStop $stop): void
    {
        if (! $this->isReachable($stop)) {
            throw new CourierException('pickup_pending', 'Collect the parcels for this drop-off first.', 409);
        }
    }

    /** Dropoff proof must satisfy every requirement the stop (or job) sets. */
    private function assertProof(CourierStop $stop, array $proofs): void
    {
        $required = $stop->effectivePodRequirements();
        $byType = collect($proofs)->groupBy('type');

        if (! empty($required['photo']) && ! $byType->has(CourierProofType::Photo->value)) {
            throw new CourierException('proof_photo_required', 'A delivery photo is required.');
        }
        if (! empty($required['signature']) && ! $byType->has(CourierProofType::Signature->value)) {
            throw new CourierException('proof_signature_required', 'The recipient signature is required.');
        }
        if (! empty($required['otp'])) {
            $entered = (string) ($byType->get(CourierProofType::Otp->value)?->first()['value'] ?? '');
            if ($entered === '' || ! hash_equals((string) $stop->otp, $entered)) {
                throw new CourierException('invalid_otp', 'The delivery code does not match.');
            }
        }
    }

    private function markFailed(CourierStop $stop, string $reasonCode, ?string $note): void
    {
        $stop->update([
            'status' => CourierStopStatus::Failed->value,
            'failure_reason_code' => $reasonCode,
            'failure_note' => $note,
            'completed_at' => now(),
        ]);
    }

    /** When every stop is finished, close the job: Completed if anything was delivered, else Failed. */
    private function finaliseIfDone(CourierOrder $order): void
    {
        $open = $order->stops()->whereIn('status', [CourierStopStatus::Pending->value, CourierStopStatus::Arrived->value])->exists();
        if ($open) {
            return;
        }

        $delivered = $order->parcels()->where('status', CourierParcelStatus::Delivered->value)->exists();
        $codStops = $order->stops()->where('cod_amount', '>', 0)->get();

        $order->update([
            'status' => ($delivered ? CourierOrderStatus::Completed : CourierOrderStatus::Failed)->value,
            'cod_collected' => $codStops->isNotEmpty() && $codStops->every(fn (CourierStop $s) => $s->status === CourierStopStatus::Completed->value),
        ]);

        if (! $delivered) {
            // Nothing reached anyone, so the customer's promo code is theirs to use again.
            app(CourierPromoService::class)->release($order);

            // Nothing reached anyone: the customer gets a prepaid fee back. After commit, and never
            // allowed to undo the outcome; courier:settle-pending retries a missed refund.
            DB::afterCommit(function () use ($order) {
                // Two independent pieces of money; one failing must not stop the other.
                try {
                    $this->earnings->refundFailed($order->fresh());
                } catch (\Throwable $e) {
                    Log::error('Courier refund failed after job failure', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                }
                try {
                    $this->earnings->payCalloutFee($order->fresh());
                } catch (\Throwable $e) {
                    Log::error('Courier call-out fee failed after job failure', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                }
            });
        }

        if ($delivered) {
            // Money is posted once the delivery is safely committed, and never allowed to undo it:
            // a bookkeeping error must not stop a driver finishing a job. courier:settle-pending
            // retries anything missed here.
            DB::afterCommit(function () use ($order) {
                try {
                    $this->earnings->settle($order->fresh());
                    // With no hold configured the sender is paid straight away; otherwise the sweep does it.
                    $this->payouts->payIfDue($order->fresh());
                    // Some parcels did not arrive: give back what belongs to them.
                    $this->partialRefunds->compensate($order->fresh());
                } catch (\Throwable $e) {
                    Log::error('Courier settlement failed after completion', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                }
            });
        }

        // Last, so a refund the customer is owed has landed before the return fee is taken from their wallet.
        if ($order->isReturnJob()) {
            // The parcels this job carried back are home: the original job's parcels are now "returned".
            app(CourierReturnService::class)->markReturned($order);
        } else {
            // Parcels refused at a drop-off for a customer-side reason come back to the sender as a return job.
            // After commit, and never allowed to undo the outcome; courier:settle-pending retries a missed one.
            DB::afterCommit(function () use ($order) {
                try {
                    app(CourierReturnService::class)->createFor($order->fresh());
                } catch (\Throwable $e) {
                    Log::error('Courier return job failed after job closed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                }
            });
        }
    }

    /** @return array{0: CourierOrder, 1: CourierStop} */
    /**
     * @param  bool  $allowFinished  let a repeat of an action that already happened through even after
     *                               the job has finished (the last drop-off finishes the job, and a
     *                               lost reply for exactly that action is the retry that matters most).
     *                               The caller must then re-check the job state for any NEW action.
     */
    private function lockStop(Driver $driver, int $stopId, bool $allowFinished = false): array
    {
        $stop = CourierStop::query()->whereKey($stopId)->lockForUpdate()->firstOrFail();
        $order = $this->lockOrder($driver, $stop->courier_order_id, $allowFinished);

        return [$order, $stop];
    }

    private function lockOrder(Driver $driver, string $orderId, bool $allowFinished = false): CourierOrder
    {
        $order = CourierOrder::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

        if ((int) $order->claimed_by_driver_id !== (int) $driver->id) {
            throw new CourierException('not_your_job', 'This job is not assigned to you.', 403);
        }
        if (! $allowFinished) {
            $this->assertJobActive($order);
        }

        return $order;
    }

    private function assertJobActive(CourierOrder $order): void
    {
        if (! in_array($order->status, [CourierOrderStatus::Assigned->value, CourierOrderStatus::InProgress->value], true)) {
            throw new CourierException('job_not_active', 'This job is no longer active.', 409);
        }
    }
}
