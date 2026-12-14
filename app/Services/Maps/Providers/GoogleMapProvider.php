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

class GoogleMapProvider implements MapProviderInterface
{
    use SortsPlacesByProximity;

    public function key(): string
    {
        return MapProviderFactory::GOOGLE;
    }

    public function geocode(string $address, ?float $biasLat = null, ?float $biasLng = null): ?PlaceResult
    {
        $key = get_map_settings('google_map_key_for_distance_matrix') ?: get_map_settings('google_map_key');
        $params = [
            'address' => $address,
            'key' => $key,
        ];
        if ($biasLat !== null && $biasLng !== null) {
            $params['location'] = "{$biasLat},{$biasLng}";
        }

        $response = Http::timeout(15)->get('https://maps.googleapis.com/maps/api/geocode/json', $params);
        if (! $response->successful()) {
            return null;
        }
        $data = $response->json();
        $result = $data['results'][0] ?? null;
        if (! $result) {
            return null;
        }

        return new PlaceResult(
            lat: (float) ($result['geometry']['location']['lat'] ?? 0),
            lng: (float) ($result['geometry']['location']['lng'] ?? 0),
            address: $result['formatted_address'] ?? $address,
            placeId: $result['place_id'] ?? null,
            name: $result['formatted_address'] ?? $address,
            raw: $result,
        );
    }

    public function reverseGeocode(float $lat, float $lng): ?PlaceResult
    {
        $key = get_map_settings('google_map_key_for_distance_matrix') ?: get_map_settings('google_map_key');
        $response = Http::timeout(15)->get('https://maps.googleapis.com/maps/api/geocode/json', [
            'latlng' => "{$lat},{$lng}",
            'key' => $key,
        ]);
        if (! $response->successful()) {
            return null;
        }
        $data = $response->json();
        $result = $data['results'][0] ?? null;
        if (! $result) {
            return null;
        }

        return new PlaceResult(
            lat: $lat,
            lng: $lng,
            address: $result['formatted_address'] ?? null,
            placeId: $result['place_id'] ?? null,
            name: $result['formatted_address'] ?? null,
            raw: $result,
        );
    }

    public function autocomplete(
        string $query,
        ?float $biasLat = null,
        ?float $biasLng = null,
        ?string $countryCode = null
    ): array {
        $key = get_map_settings('google_map_key') ?: get_map_settings('google_map_key_for_distance_matrix');
        $body = [
            'input' => $query,
        ];
        if ($biasLat !== null && $biasLng !== null) {
            $body['locationBias'] = [
                'circle' => [
                    'center' => [
                        'latitude' => $biasLat,
                        'longitude' => $biasLng,
                    ],
                    'radius' => 50000.0,
                ],
            ];
        }
        $country = $this->normalizeCountryCode($countryCode);
        if ($country !== null) {
            $body['includedRegionCodes'] = [strtoupper($country)];
        }

        $response = Http::timeout(15)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'X-Goog-Api-Key' => $key,
            ])
            ->post('https://places.googleapis.com/v1/places:autocomplete', $body);

        if (! $response->successful()) {
            Log::warning('Google autocomplete failed', ['body' => $response->body()]);

            return [];
        }

        $suggestions = [];
        foreach ($response->json('suggestions') ?? [] as $row) {
            $prediction = $row['placePrediction'] ?? null;
            if (! $prediction) {
                continue;
            }
            $suggestions[] = new PlaceSuggestion(
                id: (string) ($prediction['placeId'] ?? ''),
                description: (string) ($prediction['text']['text'] ?? ''),
                primaryText: $prediction['structuredFormat']['mainText']['text'] ?? null,
                secondaryText: $prediction['structuredFormat']['secondaryText']['text'] ?? null,
            );
        }

        return $suggestions;
    }

    public function placeDetails(string $placeId): ?PlaceResult
    {
        $key = get_map_settings('google_map_key') ?: get_map_settings('google_map_key_for_distance_matrix');
        $response = Http::timeout(15)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'X-Goog-Api-Key' => $key,
                'X-Goog-FieldMask' => 'id,displayName,formattedAddress,location',
            ])
            ->get('https://places.googleapis.com/v1/places/'.urlencode($placeId));

        if (! $response->successful()) {
            return null;
        }
        $data = $response->json();

        return new PlaceResult(
            lat: isset($data['location']['latitude']) ? (float) $data['location']['latitude'] : null,
            lng: isset($data['location']['longitude']) ? (float) $data['location']['longitude'] : null,
            address: $data['formattedAddress'] ?? null,
            placeId: $data['id'] ?? $placeId,
            name: $data['displayName']['text'] ?? ($data['formattedAddress'] ?? null),
            raw: $data,
        );
    }

    public function directions(
        float $originLat,
        float $originLng,
        float $destLat,
        float $destLng,
        array $waypoints = []
    ): ?RouteResult {
        $key = get_map_settings('google_map_key_for_distance_matrix') ?: get_map_settings('google_map_key');
        $params = [
            'origin' => "{$originLat},{$originLng}",
            'destination' => "{$destLat},{$destLng}",
            'key' => $key,
        ];
        if ($waypoints !== []) {
            $params['waypoints'] = collect($waypoints)
                ->map(fn ($w) => ($w['lat'] ?? $w['latitude']).','.($w['lng'] ?? $w['longitude']))
                ->implode('|');
        }

        $response = Http::timeout(20)->get('https://maps.googleapis.com/maps/api/directions/json', $params);
        if (! $response->successful()) {
            return null;
        }
        $data = $response->json();
        if (($data['status'] ?? '') !== 'OK') {
            Log::warning('Google directions failed', ['status' => $data['status'] ?? null, 'error' => $data['error_message'] ?? null]);

            return null;
        }

        $route = $data['routes'][0] ?? null;
        $leg = $route['legs'][0] ?? null;
        if (! $route || ! $leg) {
            return null;
        }

        $distance = 0;
        $duration = 0;
        foreach ($route['legs'] as $routeLeg) {
            $distance += (float) ($routeLeg['distance']['value'] ?? 0);
            $duration += (int) ($routeLeg['duration']['value'] ?? 0);
        }

        return new RouteResult(
            distanceMeters: $distance,
            durationSeconds: $duration,
            encodedPolyline: $route['overview_polyline']['points'] ?? null,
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
        $key = get_map_settings('google_map_key_for_distance_matrix') ?: get_map_settings('google_map_key');
        $params = [
            'units' => 'imperial',
            'origins' => "{$originLat},{$originLng}",
            'destinations' => "{$destLat},{$destLng}",
            'key' => $key,
        ];
        if ($traffic) {
            $params['departure_time'] = 'now';
        }

        $response = Http::timeout(20)->get('https://maps.googleapis.com/maps/api/distancematrix/json', $params);
        if (! $response->successful()) {
            return null;
        }
        $decoded = json_decode($response->body());
        $element = $decoded->rows[0]->elements[0] ?? null;
        if (! $element || ($element->status ?? '') !== 'OK') {
            return null;
        }

        $duration = isset($element->duration_in_traffic)
            ? (int) $element->duration_in_traffic->value
            : (int) ($element->duration->value ?? 0);

        return new MatrixResult(
            distanceMeters: isset($element->distance) ? (float) $element->distance->value : null,
            durationSeconds: $duration,
            legacyGoogleResponse: $decoded,
            raw: (array) $decoded,
        );
    }

    public function clientConfig(): MapClientConfig
    {
        return new MapClientConfig(
            provider: $this->key(),
            googleMapKey: get_map_settings('google_map_key'),
            capabilities: [
                'supports_traffic' => true,
                'supports_satellite' => true,
                'supports_street_view' => true,
                'supports_hybrid' => true,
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
