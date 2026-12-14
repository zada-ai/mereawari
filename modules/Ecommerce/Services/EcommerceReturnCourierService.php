<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\Log;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Enums\CourierStopStatus;
use Modules\Courier\Enums\CourierStopType;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Ecommerce\Enums\EcommerceReturnStatus as Status;
use Modules\Ecommerce\Models\EcommerceReturnRequest;

/**
 * @group Ecommerce-Service-ReturnCourier
 *
 * The pickup leg of a customer return: a platform-funded Courier job from the customer to the seller, linked by the
 * source `(ecommerce_return, return id, pickup[_N])` so it is created once. The customer gives the driver a pickup
 * code; the seller gives a receive code at the drop-off. Progress is mirrored onto the return by [sync], called from
 * Courier's source-changed event and by the repair sweep.
 */
class EcommerceReturnCourierService
{
    public const SOURCE = 'ecommerce_return';

    public static function enabled(): bool
    {
        return EcommerceCourierService::enabled();
    }

    /** Create the pickup job for an approved return. Safe to call again. */
    public function handoff(int $returnId): ?EcommerceReturnRequest
    {
        if (! self::enabled()) {
            return null;
        }
        $return = EcommerceReturnRequest::query()->with(['order', 'subOrder.store.user'])->find($returnId);
        if (! $return || $return->courier_order_id || $return->status !== Status::Approved) {
            return $return;
        }

        try {
            $job = app(\Modules\Courier\Services\CourierOrderService::class)->create($this->payload($return, $this->nextLeg($return)));
        } catch (CourierException $e) {
            Log::warning('Ecommerce return pickup failed', ['return_id' => $return->id, 'code' => $e->errorCode, 'message' => $e->getMessage()]);

            return $return;
        } catch (\Throwable $e) {
            Log::error('Ecommerce return pickup crashed', ['return_id' => $return->id, 'message' => $e->getMessage()]);

            return $return;
        }

        // Creating the job already announces it, so the sync may have linked the return first: record the link either way.
        \Illuminate\Support\Facades\DB::transaction(function () use ($return, $job) {
            $locked = EcommerceReturnRequest::query()->whereKey($return->id)->lockForUpdate()->first();
            if ($locked && in_array($locked->status, [Status::Approved, Status::PickupScheduled], true) && (! $locked->courier_order_id || $locked->courier_order_id === $job->id)) {
                $locked->update(['courier_order_id' => $job->id, 'pickup_unavailable_at' => null]);
            }
        });
        $this->sync($return->id);

        return $return->fresh();
    }

    /** Offer the pickup again after nobody took it (admin action). */
    public function retry(int $returnId): ?EcommerceReturnRequest
    {
        $return = EcommerceReturnRequest::query()->find($returnId);
        if (! $return || $return->status !== Status::Approved || ! $return->pickup_unavailable_at) {
            return $return;
        }
        EcommerceReturnRequest::query()->whereKey($return->id)->where('status', Status::Approved->value)->update(['courier_order_id' => null]);

        return $this->handoff($returnId);
    }

    /** Mirror the pickup job onto the return. Each step is a guarded transition, so repeats and races change nothing. */
    public function sync(int $returnId): void
    {
        if (! self::enabled()) {
            return;
        }
        $return = EcommerceReturnRequest::query()->find($returnId);
        if (! $return || ! in_array($return->status, [Status::Approved, Status::PickupScheduled, Status::PickedUp], true)) {
            return;
        }

        $query = CourierOrder::query()->where('source_type', self::SOURCE)->where('source_id', (string) $return->id)->with(['stops', 'driver']);
        $job = $return->courier_order_id ? (clone $query)->whereKey($return->courier_order_id)->first() : null;
        $job ??= $query->get()->sortByDesc(fn ($j) => $j->leg === 'pickup' ? 1 : (int) substr((string) $j->leg, 7))->first();
        if (! $job) {
            return;
        }
        if ($return->courier_order_id !== $job->id) {
            EcommerceReturnRequest::query()->whereKey($return->id)->whereIn('status', [Status::Approved->value, Status::PickupScheduled->value, Status::PickedUp->value])->update(['courier_order_id' => $job->id]);
        }

        $service = app(EcommerceReturnService::class);
        $pickup = $job->stops->firstWhere('type', CourierStopType::Pickup->value);
        $drop = $job->stops->firstWhere('type', CourierStopType::Dropoff->value);
        $pickedUp = $pickup?->status === CourierStopStatus::Completed->value;
        $status = CourierOrderStatus::from($job->status);
        $driver = $job->driver?->name;

        if ($status === CourierOrderStatus::Completed) {
            $service->markReceived($return->id);
        } elseif ($status->isTerminal()) {
            if ($pickedUp) {
                $service->markPickedUp($return->id);
                $service->markCourierProblem($return->id, $drop?->failure_reason_code ?: $status->value);
            } elseif ($pickup?->status === CourierStopStatus::Failed->value) {
                $service->markLapsed($return->id, (string) $pickup->failure_reason_code);
            } else {
                $service->markPickupUnavailable($return->id);
            }
        } elseif ($pickedUp) {
            $service->markPickedUp($return->id);
        } elseif ($job->claimed_by_driver_id !== null) {
            $service->markPickupScheduled($return->id, $driver);
        }
    }

    /** Withdraw an unfinished pickup job (the customer cancelled). */
    public function cancelOpenJob(EcommerceReturnRequest $return, string $by = 'customer'): void
    {
        if (! $return->courier_order_id || ! self::enabled()) {
            return;
        }
        $job = CourierOrder::query()->find($return->courier_order_id);
        if (! $job || CourierOrderStatus::from($job->status)->isTerminal()) {
            return;
        }
        try {
            app(\Modules\Courier\Services\CourierOrderService::class)->cancel($job, 'order_cancelled', $by);
        } catch (CourierException $e) {
            Log::warning('Could not withdraw the return pickup job', ['return_id' => $return->id, 'message' => $e->getMessage()]);
        }
    }

    /** Repair sweep: create missing pickup jobs and mirror any job whose event was missed. */
    public function sweep(): array
    {
        if (! self::enabled()) {
            return ['handed_off' => 0, 'synced' => 0];
        }

        $handedOff = 0;
        EcommerceReturnRequest::query()->where('status', Status::Approved->value)->whereNull('courier_order_id')->whereNull('pickup_unavailable_at')
            ->where('updated_at', '<=', now()->subMinutes(2))->orderBy('id')->limit(100)->pluck('id')
            ->each(function ($id) use (&$handedOff) {
                if ($this->handoff((int) $id)?->courier_order_id) {
                    $handedOff++;
                }
            });

        $synced = 0;
        EcommerceReturnRequest::query()->whereIn('status', [Status::Approved->value, Status::PickupScheduled->value, Status::PickedUp->value])
            ->whereNotNull('courier_order_id')->orderBy('id')->limit(200)->pluck('id')
            ->each(function ($id) use (&$synced) {
                $this->sync((int) $id);
                $synced++;
            });

        return ['handed_off' => $handedOff, 'synced' => $synced];
    }

    private function nextLeg(EcommerceReturnRequest $return): string
    {
        $made = CourierOrder::query()->where('source_type', self::SOURCE)->where('source_id', (string) $return->id)->count();

        return $made === 0 ? 'pickup' : 'pickup_'.($made + 1);
    }

    /** @return array<string, mixed> */
    private function payload(EcommerceReturnRequest $return, string $leg): array
    {
        $order = $return->order;
        $sub = $return->subOrder;
        $store = $sub->store;
        $cost = (float) $return->return_shipping_cost > 0 ? (float) $return->return_shipping_cost : $sub->courier_total_price;

        return [
            'source_type' => self::SOURCE,
            'source_id' => (string) $return->id,
            'leg' => $leg,
            'user_id' => null,
            'channel' => 'ecommerce',
            'zone_id' => $order->zone_id,
            'payment_method' => 'platform_funded',
            'payer' => 'sender',
            'service_level' => 'standard',
            'dispatch_mode' => 'pool',
            'pool_window_minutes' => EcommerceCourierService::poolMinutes(),
            'notes' => 'Return '.$return->return_no.' for order '.$sub->sub_order_no,
            'fee_override' => $cost !== null && $sub->courier_driver_amount !== null
                ? ['total_price' => $cost, 'driver_amount' => $sub->courier_driver_amount]
                : null,
            'stops' => [
                [
                    'type' => 'pickup',
                    'address' => $order->delivery_address,
                    'latitude' => (float) $order->delivery_latitude,
                    'longitude' => (float) $order->delivery_longitude,
                    'contact_name' => $order->contact_name,
                    'contact_mobile' => $order->contact_phone,
                    'instructions' => 'Return '.$return->return_no.': ask the customer for the pickup code.',
                    'otp' => $return->pickup_code,
                    'pod_requirements' => ['photo' => false, 'otp' => true, 'signature' => false],
                ],
                [
                    'type' => 'dropoff',
                    'address' => trim(($store->address ?? '').' '.($store->city ?? '')),
                    'latitude' => (float) $store->latitude,
                    'longitude' => (float) $store->longitude,
                    'contact_name' => $store->name,
                    'contact_mobile' => $store->user?->mobile,
                    'instructions' => 'Returned goods for '.$sub->sub_order_no.': ask the seller for the receive code.',
                    'otp' => $return->receive_code,
                    'cod_amount' => 0,
                    'pod_requirements' => ['photo' => false, 'otp' => true, 'signature' => false],
                ],
            ],
            'parcels' => [[
                'pickup_index' => 0,
                'dropoff_index' => 1,
                'description' => 'Return '.$return->return_no,
                'weight_kg' => null,
                'declared_value' => (float) $return->items_refund,
            ]],
        ];
    }
}
