<?php

namespace Modules\Ecommerce\Services;

use App\Services\Maps\MapProviderFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-Tracking
 *
 * The road path for the leg of the journey the track screen is showing (courier to seller, then on to the customer), from
 * whichever map provider the admin configured. The server never knows where the courier is (that lives in Firebase), so the
 * app passes the position it last saw; with none, the leg to the customer starts at the seller and the leg to the seller has
 * no route.
 *
 * Cost guard: one provider call per package and leg per minute. Inside that minute everybody asking gets the same answer,
 * a failed lookup included, so polling customers (or one varying the position) cannot multiply paid calls. Any failure
 * returns null and the app keeps its straight line: tracking never fails because routing did.
 */
class EcommerceTrackingRouteService
{
    public const CACHE_SECONDS = 60;

    /**
     * @param  array{lat: float, lng: float}|null  $from  the courier's position as the app last saw it
     * @return array{leg: string, polyline: string, distance_m: float, duration_s: int}|null
     */
    public function forLeg(EcommerceSubOrder $sub, string $state, ?array $from): ?array
    {
        if (! in_array($state, ['to_seller', 'to_customer'], true) || ! self::enabled() || ! MapProviderFactory::usesRoadRouting()) {
            return null;
        }
        $sub->loadMissing(['order', 'store']);
        $toSeller = $state === 'to_seller';
        $target = $toSeller
            ? [$sub->store?->latitude, $sub->store?->longitude]
            : [$sub->order?->delivery_latitude, $sub->order?->delivery_longitude];
        $origin = $from ?? ($toSeller ? null : ($sub->store?->latitude !== null && $sub->store?->longitude !== null ? ['lat' => (float) $sub->store->latitude, 'lng' => (float) $sub->store->longitude] : null));
        if ($origin === null || in_array(null, $target, true)) {
            return null;
        }

        $key = "ecommerce:tracking-route:{$sub->id}:{$state}";
        $hit = Cache::get($key);
        if (is_array($hit)) {
            return $hit['route'];
        }

        $route = null;
        try {
            $result = MapProviderFactory::active()->directions($origin['lat'], $origin['lng'], (float) $target[0], (float) $target[1]);
            if ($result && $result->encodedPolyline) {
                $route = [
                    'leg' => $state,
                    'polyline' => $result->encodedPolyline,
                    'distance_m' => (float) $result->distanceMeters,
                    'duration_s' => (int) $result->durationSeconds,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Tracking route lookup failed', ['sub_order' => $sub->id, 'error' => $e->getMessage()]);
        }
        Cache::put($key, ['route' => $route], self::CACHE_SECONDS);

        return $route;
    }

    public static function enabled(): bool
    {
        return (string) (get_settings('ecommerce_tracking_route_enabled') ?? '1') !== '0';
    }
}
