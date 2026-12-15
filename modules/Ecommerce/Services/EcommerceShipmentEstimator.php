<?php

namespace Modules\Ecommerce\Services;

use Carbon\CarbonImmutable;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Support\EcommerceGeo;

/**
 * @group Ecommerce-Service-ShipmentEstimator
 *
 * When each package (one seller's share of an order) should reach the customer. An estimate, not a courier promise:
 * the time the seller still needs (to confirm and pack) + the courier's travel + the usual hand-over buffer, the same
 * packing / minutes-per-km / buffer the product page uses, with a road factor on the straight-line distance. It is
 * worked out again at every stage (placed, confirmed, packed, courier assigned, on the way) so it improves as the
 * package moves, but small moves (under 10 minutes) are ignored so the customer does not watch it jitter. The first
 * estimate is kept, so a delay can be told as "was 5 pm, now tomorrow 11 am".
 */
class EcommerceShipmentEstimator
{
    public const DEFAULT_CONFIRM_MINS = 30;

    public const DEFAULT_ROAD_FACTOR = 1.3;

    /** A new estimate this close to the current one is not worth telling the customer about. */
    public const MIN_SHIFT_MINS = 10;

    public function __construct(private readonly EcommerceDeliveryEstimateService $eta)
    {
    }

    /** The estimate right now for a package, or null when it is over (delivered, cancelled...) or cannot be told (no coordinates). */
    public function estimate(EcommerceSubOrder $sub, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        if ($sub->status === Status::Delivered || $sub->status->isDead()) {
            return null;
        }
        $now ??= CarbonImmutable::now();

        $sub->loadMissing(['order', 'store']);
        $order = $sub->order;
        $store = $sub->store;
        if (! $order || ! $store || $store->latitude === null || $store->longitude === null || $order->delivery_latitude === null || $order->delivery_longitude === null) {
            return null;
        }

        $km = $this->roadKm((float) $store->latitude, (float) $store->longitude, (float) $order->delivery_latitude, (float) $order->delivery_longitude);
        $packing = (int) $store->preparation_time_mins;
        $at = fn ($t) => $t ? CarbonImmutable::instance($t) : $now;

        $arrival = match ($sub->status) {
            // Not answered yet: the seller still has to confirm, then pack, then the courier travels.
            Status::PendingPayment, Status::Placed => $this->later($now, $at($sub->created_at)->addMinutes($this->confirmMins()))->addMinutes($this->eta->etaMinutes($packing, $km)),
            Status::SellerConfirmed => $this->later($now, $at($sub->confirmed_at))->addMinutes($this->eta->etaMinutes($packing, $km)),
            Status::OutForDelivery => $this->later($now, $at($sub->picked_up_at))->addMinutes($this->eta->etaMinutes(0, $km)),
            // Packed, waiting for or with a courier on the way to the seller.
            default => $this->later($now, $at($sub->packed_at))->addMinutes($this->eta->etaMinutes(0, $km)),
        };

        return $this->tell($now, $arrival);
    }

    /**
     * What the checkout tells before an order exists: the seller still has to confirm and pack, then the courier travels.
     * The same sum as a new package gets once placed, so the day promised at checkout is the day the order screen shows.
     */
    public function forNewOrder(\Modules\Ecommerce\Models\EcommerceStore $store, float $lat, float $lng, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        if ($store->latitude === null || $store->longitude === null) {
            return null;
        }
        $now ??= CarbonImmutable::now();
        $km = $this->roadKm((float) $store->latitude, (float) $store->longitude, $lat, $lng);

        return $this->tell($now, $now->addMinutes($this->confirmMins() + $this->eta->etaMinutes((int) $store->preparation_time_mins, $km)));
    }

    /** In 5-minute steps, and never in the past. */
    private function tell(CarbonImmutable $now, CarbonImmutable $arrival): CarbonImmutable
    {
        $minutes = (int) ceil($arrival->minute / 5) * 5;

        return $this->later($now, $arrival->setTime($arrival->hour, 0)->addMinutes($minutes));
    }

    /** Straight-line distance with the road factor: a road is longer than the crow flies. */
    private function roadKm(float $fromLat, float $fromLng, float $toLat, float $toLng): float
    {
        return EcommerceGeo::distanceKm($fromLat, $fromLng, $toLat, $toLng)
            * max(1.0, (float) (get_settings('ecommerce_estimate_road_factor') ?: self::DEFAULT_ROAD_FACTOR));
    }

    /**
     * Set the package's estimate columns for its current state. Called while it is being saved (no save of its own).
     * A small move from the estimate it already has is ignored; the first promise is kept in `original_estimate_at`.
     */
    public function apply(EcommerceSubOrder $sub): void
    {
        if ($sub->status === Status::Delivered) {
            return;   // what was told stays as the record
        }
        if ($sub->status->isDead()) {
            $sub->estimated_delivery_at = null;

            return;
        }

        $new = $this->estimate($sub);
        if ($new === null) {
            return;
        }
        $current = $sub->estimated_delivery_at;
        if ($current && abs($new->diffInMinutes(CarbonImmutable::instance($current), false)) < self::MIN_SHIFT_MINS) {
            return;
        }

        $sub->estimated_delivery_at = $new;
        $sub->original_estimate_at ??= $new;
    }

    /** The estimate to show: the stored one, or a fresh one for a package from before estimates existed. */
    public function shown(EcommerceSubOrder $sub): ?CarbonImmutable
    {
        if ($sub->status === Status::Delivered || $sub->status->isDead()) {
            return null;
        }

        return $sub->estimated_delivery_at ? CarbonImmutable::instance($sub->estimated_delivery_at) : $this->estimate($sub);
    }

    /** A live package whose estimate has passed. */
    public function runningLate(EcommerceSubOrder $sub, ?CarbonImmutable $now = null): bool
    {
        $at = $this->shown($sub);

        return $at !== null && ($now ?? CarbonImmutable::now())->greaterThan($at);
    }

    private function later(CarbonImmutable $a, CarbonImmutable $b): CarbonImmutable
    {
        return $a->greaterThan($b) ? $a : $b;
    }

    private function confirmMins(): int
    {
        return max(0, (int) (get_settings('ecommerce_estimate_confirm_mins') ?: self::DEFAULT_CONFIRM_MINS));
    }
}
