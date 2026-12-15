<?php

namespace App\Services\Maps\Providers;

use App\Services\Maps\DTO\MapClientConfig;
use App\Services\Maps\DTO\MatrixResult;
use App\Services\Maps\DTO\PlaceResult;
use App\Services\Maps\DTO\PlaceSuggestion;
use App\Services\Maps\DTO\RouteResult;
use App\Services\Maps\MapConfigRepository;
use App\Services\Maps\MapProviderFactory;
use App\Services\Maps\MapProviderInterface;
use App\Services\Maps\SortsPlacesByProximity;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OsmMapProvider implements MapProviderInterface
{
    use SortsPlacesByProximity;

    private const NOMINATIM = 'https://nominatim.openstreetmap.org';

    private const OSRM = 'https://routing.openstreetmap.de/routed-car';

    public function key(): string
    {
        return MapProviderFactory::OSM;
    }

    public function geocode(string $address, ?float $biasLat = null, ?float $biasLng = null): ?PlaceResult
    {
        $params = [
            'q' => $address,
            'format' => 'json',
            'limit' => 1,
        ];
        if ($biasLat !== null && $biasLng !== null) {
            $params['viewbox'] = ($biasLng - 0.5).','.($biasLat + 0.5).','.($biasLng + 0.5).','.($biasLat - 0.5);
            $params['bounded'] = 0;
        }

        $response = Http::timeout(15)
            ->withHeaders(['User-Agent' => 'RebytesTaxiFood/1.0'])
            ->get(self::NOMINATIM.'/search', $params);

        if (! $response->successful() || empty($response->json())) {
            return null;
        }
        $row = $response->json()[0];

        return new PlaceResult(
            lat: (float) $row['lat'],
            lng: (float) $row['lon'],
            address: $row['display_name'] ?? $address,
            placeId: isset($row['place_id']) ? (string) $row['place_id'] : null,
            name: $row['display_name'] ?? $address,
            raw: $row,
        );
    }

    public function reverseGeocode(float $lat, float $lng): ?PlaceResult
    {
        $response = Http::timeout(15)
            ->withHeaders(['User-Agent' => 'RebytesTaxiFood/1.0'])
            ->get(self::NOMINATIM.'/reverse', [
                'lat' => $lat,
                'lon' => $lng,
                'format' => 'json',
            ]);

        if (! $response->successful()) {
            return null;
        }
        $row = $response->json();
        if (! isset($row['display_name'])) {
            return null;
        }

        return new PlaceResult(
            lat: $lat,
            lng: $lng,
            address: $row['display_name'],
            placeId: isset($row['place_id']) ? (string) $row['place_id'] : null,
            name: $row['display_name'],
            raw: $row,
        );
    }

    public function autocomplete(
        string $query,
        ?float $biasLat = null,
        ?float $biasLng = null,
        ?string $countryCode = null
    ): array {
        $params = [
            'q' => $query,
            'format' => 'json',
            'addressdetails' => 1,
            // Fetch extra rows so proximity sort can pick nearby matches.
            'limit' => 25,
        ];

        $country = $this->normalizeCountryCode($countryCode);
        if ($country !== null) {
            $params['countrycodes'] = $country;
        }

        // Soft locality bias (Nominatim does not sort by distance itself).
        if ($biasLat !== null && $biasLng !== null) {
            $delta = 1.0;
            $params['viewbox'] = ($biasLng - $delta).','.($biasLat + $delta).','.($biasLng + $delta).','.($biasLat - $delta);
            $params['bounded'] = 0;
        }

        $response = Http::timeout(15)
            ->withHeaders(['User-Agent' => 'RebytesTaxiFood/1.0'])
            ->get(self::NOMINATIM.'/search', $params);

        if (! $response->successful()) {
            return [];
        }

        $suggestions = [];
        foreach ($response->json() as $row) {
            $suggestions[] = new PlaceSuggestion(
                id: (string) ($row['place_id'] ?? Str::uuid()),
                description: (string) ($row['display_name'] ?? ''),
                primaryText: $row['name'] ?? ($row['display_name'] ?? null),
                secondaryText: $row['display_name'] ?? null,
                lat: isset($row['lat']) ? (float) $row['lat'] : null,
                lng: isset($row['lon']) ? (float) $row['lon'] : null,
            );
        }

        return array_slice(
            $this->sortSuggestionsByProximity($suggestions, $biasLat, $biasLng),
            0,
            8
        );
    }

    public function placeDetails(string $placeId): ?PlaceResult
    {
        // Nominatim lookup by place_id
        $response = Http::timeout(15)
            ->withHeaders(['User-Agent' => 'RebytesTaxiFood/1.0'])
            ->get(self::NOMINATIM.'/lookup', [
                'osm_ids' => $placeId,
                'format' => 'json',
            ]);

        if ($response->successful() && ! empty($response->json())) {
            $row = $response->json()[0];

            return new PlaceResult(
                lat: isset($row['lat']) ? (float) $row['lat'] : null,
                lng: isset($row['lon']) ? (float) $row['lon'] : null,
                address: $row['display_name'] ?? null,
                placeId: $placeId,
                name: $row['display_name'] ?? null,
                raw: $row,
            );
        }

        // Fallback: treat placeId as "lat,lng" or Nominatim place_id via reverse details already held by client
        if (str_contains($placeId, ',')) {
            [$lat, $lng] = array_map('floatval', explode(',', $placeId, 2));

            return $this->reverseGeocode($lat, $lng);
        }

        return null;
    }

    public function directions(
        float $originLat,
        float $originLng,
        float $destLat,
        float $destLng,
        array $waypoints = []
    ): ?RouteResult {
        $coords = ["{$originLng},{$originLat}"];
        foreach ($waypoints as $w) {
            $lat = $w['lat'] ?? $w['latitude'] ?? null;
            $lng = $w['lng'] ?? $w['longitude'] ?? null;
            if ($lat === null || $lng === null) {
                continue;
            }
            $coords[] = "{$lng},{$lat}";
        }
        $coords[] = "{$destLng},{$destLat}";

        $url = self::OSRM.'/route/v1/driving/'.implode(';', $coords).'?overview=full&alternatives=false&steps=false';

        try {
            $response = Http::timeout(20)->get($url);
        } catch (\Throwable $e) {
            Log::warning('OSM directions failed', ['error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            return null;
        }
        $data = $response->json();
        $route = $data['routes'][0] ?? null;
        if (! $route) {
            return null;
        }

        return new RouteResult(
            distanceMeters: isset($route['distance']) ? (float) $route['distance'] : null,
            durationSeconds: isset($route['duration']) ? (int) round($route['duration']) : null,
            encodedPolyline: $route['geometry'] ?? null,
            raw: $data,
        );
    }

    public function distanceMatrix(
        float $originLat,
        float $originLng,
        float $destLat,
        float $destLng,
        bool $traffic = false
    ): ?MatrixResult {
        $route = $this->directions($originLat, $originLng, $destLat, $destLng);
        if (! $route) {
            return null;
        }

        return new MatrixResult(
            distanceMeters: $route->distanceMeters,
            durationSeconds: $route->durationSeconds,
            encodedPolyline: $route->encodedPolyline,
            raw: $route->raw,
        );
    }

    public function clientConfig(): MapClientConfig
    {
        $tiles = app(MapConfigRepository::class)->osmTileUrlTemplate();

        return new MapClientConfig(
            provider: $this->key(),
            tileUrlTemplate: $tiles['tile_url_template'],
            tileAttribution: $tiles['tile_attribution'],
            mapboxPublicKey: get_map_settings('mapbox_public_key'),
            capabilities: [
                'supports_traffic' => false,
                'supports_satellite' => false,
                'supports_street_view' => false,
                'supports_hybrid' => false,
            ],
            osmTileSettings: [
                'enable_mapbox' => filter_var(get_map_settings('enable_mapbox') ?? false, FILTER_VALIDATE_BOOLEAN),
                'mapbox_public_key' => get_map_settings('mapbox_public_key'),
                'enable_thunderforest' => filter_var(get_map_settings('enable_thunderforest') ?? false, FILTER_VALIDATE_BOOLEAN),
                'thunderforest_api_key' => get_map_settings('thunderforest_api_key'),
                'enable_stadia' => filter_var(get_map_settings('enable_stadia') ?? false, FILTER_VALIDATE_BOOLEAN),
                'stadia_api_key' => get_map_settings('stadia_api_key'),
            ],
        );
    }
}
