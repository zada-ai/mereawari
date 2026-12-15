<?php

namespace App\Services\Maps\Providers;

use App\Services\Maps\DTO\MapClientConfig;
use App\Services\Maps\DTO\MatrixResult;
use App\Services\Maps\DTO\PlaceResult;
use App\Services\Maps\DTO\PlaceSuggestion;
use App\Services\Maps\DTO\RouteResult;
use App\Services\Maps\MapProviderFactory;
use App\Services\Maps\MapProviderInterface;
use App\Services\Maps\SortsPlacesByProximity;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MapboxMapProvider implements MapProviderInterface
{
    use SortsPlacesByProximity;

    public function key(): string
    {
        return MapProviderFactory::MAPBOX;
    }

    private function accessToken(): string
    {
        return (string) (get_map_settings('mapbox_secret_key')
            ?: get_map_settings('mapbox_public_key')
            ?: '');
    }

    private function publicToken(): string
    {
        return (string) (get_map_settings('mapbox_public_key') ?: $this->accessToken());
    }

    public function geocode(string $address, ?float $biasLat = null, ?float $biasLng = null): ?PlaceResult
    {
        $token = $this->accessToken();
        if ($token === '') {
            return null;
        }

        $params = [
            'access_token' => $token,
            'limit' => 1,
        ];
        if ($biasLat !== null && $biasLng !== null) {
            $params['proximity'] = "{$biasLng},{$biasLat}";
        }

        $response = Http::timeout(15)->get(
            'https://api.mapbox.com/geocoding/v5/mapbox.places/'.rawurlencode($address).'.json',
            $params
        );

        if (! $response->successful()) {
            return null;
        }
        $feature = $response->json('features.0');
        if (! $feature) {
            return null;
        }

        return new PlaceResult(
            lat: isset($feature['center'][1]) ? (float) $feature['center'][1] : null,
            lng: isset($feature['center'][0]) ? (float) $feature['center'][0] : null,
            address: $feature['place_name'] ?? $address,
            placeId: $feature['id'] ?? null,
            name: $feature['text'] ?? ($feature['place_name'] ?? $address),
            raw: $feature,
        );
    }

    public function reverseGeocode(float $lat, float $lng): ?PlaceResult
    {
        $token = $this->accessToken();
        if ($token === '') {
            return null;
        }

        $response = Http::timeout(15)->get(
            "https://api.mapbox.com/geocoding/v5/mapbox.places/{$lng},{$lat}.json",
            [
                'access_token' => $token,
                'limit' => 1,
            ]
        );

        if (! $response->successful()) {
            return null;
        }
        $feature = $response->json('features.0');
        if (! $feature) {
            return null;
        }

        return new PlaceResult(
            lat: $lat,
            lng: $lng,
            address: $feature['place_name'] ?? null,
            placeId: $feature['id'] ?? null,
            name: $feature['text'] ?? ($feature['place_name'] ?? null),
            raw: $feature,
        );
    }

    public function autocomplete(
        string $query,
        ?float $biasLat = null,
        ?float $biasLng = null,
        ?string $countryCode = null
    ): array {
        $token = $this->accessToken();
        if ($token === '' || trim($query) === '') {
            return [];
        }

        $params = [
            'access_token' => $token,
            'autocomplete' => 'true',
            'limit' => 10,
        ];
        if ($biasLat !== null && $biasLng !== null) {
            $params['proximity'] = "{$biasLng},{$biasLat}";
        }
        $country = $this->normalizeCountryCode($countryCode);
        if ($country !== null) {
            $params['country'] = $country;
        }

        $response = Http::timeout(15)->get(
            'https://api.mapbox.com/geocoding/v5/mapbox.places/'.rawurlencode($query).'.json',
            $params
        );

        if (! $response->successful()) {
            Log::warning('Mapbox autocomplete failed', ['body' => $response->body()]);

            return [];
        }

        $suggestions = [];
        foreach ($response->json('features') ?? [] as $feature) {
            $suggestions[] = new PlaceSuggestion(
                id: (string) ($feature['id'] ?? ''),
                description: (string) ($feature['place_name'] ?? ''),
                primaryText: $feature['text'] ?? null,
                secondaryText: $feature['place_name'] ?? null,
                lat: isset($feature['center'][1]) ? (float) $feature['center'][1] : null,
                lng: isset($feature['center'][0]) ? (float) $feature['center'][0] : null,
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
        // Mapbox geocoding returns coords on autocomplete; id lookup via retrieve not always available on older tokens.
        // Treat feature id as forward query fallback.
        return $this->geocode($placeId);
    }

    public function directions(
        float $originLat,
        float $originLng,
        float $destLat,
        float $destLng,
        array $waypoints = []
    ): ?RouteResult {
        $token = $this->accessToken();
        if ($token === '') {
            return null;
        }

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

        $response = Http::timeout(20)->get(
            'https://api.mapbox.com/directions/v5/mapbox/driving/'.implode(';', $coords),
            [
                'access_token' => $token,
                'geometries' => 'polyline',
                'overview' => 'full',
            ]
        );

        if (! $response->successful()) {
            Log::warning('Mapbox directions failed', ['body' => $response->body()]);

            return null;
        }

        $route = $response->json('routes.0');
        if (! $route) {
            return null;
        }

        return new RouteResult(
            distanceMeters: isset($route['distance']) ? (float) $route['distance'] : null,
            durationSeconds: isset($route['duration']) ? (int) round($route['duration']) : null,
            encodedPolyline: $route['geometry'] ?? null,
            raw: $response->json(),
        );
    }

    public function distanceMatrix(
        float $originLat,
        float $originLng,
        float $destLat,
        float $destLng,
        bool $traffic = false
    ): ?MatrixResult {
        $token = $this->accessToken();
        if ($token === '') {
            return null;
        }

        $profile = $traffic ? 'mapbox/driving-traffic' : 'mapbox/driving';
        $coords = "{$originLng},{$originLat};{$destLng},{$destLat}";

        $response = Http::timeout(20)->get(
            "https://api.mapbox.com/directions-matrix/v1/{$profile}/{$coords}",
            [
                'access_token' => $token,
                'annotations' => 'distance,duration',
            ]
        );

        if ($response->successful()
            && isset($response->json()['distances'][0][1], $response->json()['durations'][0][1])) {
            return new MatrixResult(
                distanceMeters: (float) $response->json('distances.0.1'),
                durationSeconds: (int) round((float) $response->json('durations.0.1')),
                raw: $response->json(),
            );
        }

        // Fallback to directions when matrix is not enabled on the token.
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
        $public = $this->publicToken();

        return new MapClientConfig(
            provider: $this->key(),
            mapboxPublicKey: $public,
            mapboxStyleUrl: 'mapbox://styles/mapbox/streets-v12',
            tileUrlTemplate: $public !== ''
                ? "https://api.mapbox.com/styles/v1/mapbox/streets-v12/tiles/{z}/{x}/{y}?access_token={$public}"
                : null,
            tileAttribution: '© Mapbox © OpenStreetMap',
            capabilities: [
                'supports_traffic' => true,
                'supports_satellite' => true,
                'supports_street_view' => false,
                'supports_hybrid' => true,
            ],
            osmTileSettings: [
                'enable_mapbox' => true,
                'mapbox_public_key' => $public,
                'enable_thunderforest' => false,
                'thunderforest_api_key' => get_map_settings('thunderforest_api_key'),
                'enable_stadia' => false,
                'stadia_api_key' => get_map_settings('stadia_api_key'),
            ],
        );
    }
}
