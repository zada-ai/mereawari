<?php

namespace Modules\Courier\Services;

use App\Services\Maps\MapProviderFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * @group Courier-Service-Route-Distance
 *
 * Real road distance for a multi-stop route from the platform's configured map provider.
 *
 * Returns null whenever the road distance cannot be had (provider off, error, no route), so the
 * caller falls back to its straight-line estimate and a map outage can never stop a quote.
 * Results are cached because a customer prices a route and then places the same route moments
 * later; that should cost one paid routing call, not two.
 */
class CourierRouteDistance
{
    private const CACHE_MINUTES = 15;

    public function __construct(private readonly CourierSettingsService $settings)
    {
    }

    /**
     * @param  list<array{latitude: float|int|string, longitude: float|int|string}>  $stops  in route order
     * @return float|null kilometres by road, or null when unavailable
     */
    public function km(array $stops): ?float
    {
        if (count($stops) < 2 || ! $this->settings->bool('courier_use_routing_api', true)) {
            return null;
        }

        $key = 'courier:route:'.md5(json_encode(array_map(
            fn ($s) => [round((float) $s['latitude'], 5), round((float) $s['longitude'], 5)],
            $stops
        )));

        $cached = Cache::get($key);
        if ($cached !== null) {
            return $cached > 0 ? (float) $cached : null;
        }

        try {
            $km = $this->fetchKm($stops);
        } catch (\Throwable $e) {
            Log::warning('Courier road distance unavailable, using estimate', ['error' => $e->getMessage()]);

            return null; // do not cache failures: the next call may well succeed
        }

        if ($km !== null && $km > 0) {
            Cache::put($key, $km, now()->addMinutes(self::CACHE_MINUTES));
        }

        return $km;
    }

    /** Overridable seam for tests; the only place that talks to the provider. */
    protected function fetchKm(array $stops): ?float
    {
        $first = $stops[0];
        $last = $stops[count($stops) - 1];
        $waypoints = array_map(
            fn ($s) => ['lat' => (float) $s['latitude'], 'lng' => (float) $s['longitude']],
            array_slice($stops, 1, -1)
        );

        $route = MapProviderFactory::active()->directions(
            (float) $first['latitude'], (float) $first['longitude'],
            (float) $last['latitude'], (float) $last['longitude'],
            $waypoints,
        );

        return $route?->distanceMeters !== null ? round($route->distanceMeters / 1000, 2) : null;
    }
}
