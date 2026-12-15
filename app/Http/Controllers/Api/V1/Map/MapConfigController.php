<?php

namespace App\Http\Controllers\Api\V1\Map;

use App\Http\Controllers\Api\V1\BaseController;
use App\Services\Maps\MapConfigRepository;
use App\Services\Maps\MapProviderFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Provider-agnostic map config + service proxy APIs.
 */
class MapConfigController extends BaseController
{
    public function __construct(
        private readonly MapConfigRepository $config
    ) {}

    public function config(Request $request): JsonResponse
    {
        $clientVersion = $request->header('X-App-Version');
        $requested = $request->query('provider');
        $provider = $requested && in_array($requested, [
            MapProviderFactory::GOOGLE,
            MapProviderFactory::OSM,
            MapProviderFactory::MAPBOX,
        ], true) ? $requested : MapProviderFactory::activeKey();

        // Older mobile builds without Mapbox SDK: fall back to OSM tiles path.
        if ($provider === MapProviderFactory::MAPBOX
            && $clientVersion
            && version_compare((string) $clientVersion, '2.8.0', '<')) {
            $provider = MapProviderFactory::OSM;
        }

        $dto = $this->config->clientConfig($provider);

        return $this->respondSuccess($dto->toArray());
    }

    public function autocomplete(Request $request): JsonResponse
    {
        $data = $request->validate([
            'query' => 'required|string|min:2|max:200',
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'country' => 'nullable|string|max:8',
            'provider' => 'nullable|string|in:google_map,open_street_map,mapbox',
        ]);

        $providerKey = $data['provider'] ?? MapProviderFactory::activeKey();
        if (! in_array($providerKey, [
            MapProviderFactory::GOOGLE,
            MapProviderFactory::OSM,
            MapProviderFactory::MAPBOX,
        ], true)) {
            $providerKey = MapProviderFactory::activeKey();
        }

        $country = $this->resolveCountryCode($data['country'] ?? null);
        $lat = isset($data['lat']) ? (float) $data['lat'] : null;
        $lng = isset($data['lng']) ? (float) $data['lng'] : null;

        $suggestions = MapProviderFactory::make($providerKey)->autocomplete(
            $data['query'],
            $lat,
            $lng,
            $country,
        );

        // Invalid/missing Mapbox tokens often yield []; fall back to OSM.
        if ($suggestions === [] && $providerKey === MapProviderFactory::MAPBOX) {
            $providerKey = MapProviderFactory::OSM;
            $suggestions = MapProviderFactory::make($providerKey)->autocomplete(
                $data['query'],
                $lat,
                $lng,
                $country,
            );
        }

        return $this->respondSuccess([
            'suggestions' => array_map(fn ($s) => $s->toArray(), $suggestions),
            'provider' => $providerKey,
        ]);
    }

    private function resolveCountryCode(?string $requested): ?string
    {
        if (is_string($requested)) {
            $code = strtolower(preg_replace('/[^a-zA-Z]/', '', $requested) ?? '');
            if (strlen($code) === 2) {
                return $code;
            }
        }

        if ((string) get_settings('enable_country_restrict_on_map') === '1') {
            $default = get_settings('default_country_code_for_mobile_app');
            if (is_string($default)) {
                $code = strtolower(preg_replace('/[^a-zA-Z]/', '', $default) ?? '');
                if (strlen($code) === 2) {
                    return $code;
                }
            }
        }

        return null;
    }

    public function geocode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'address' => 'required|string|min:2|max:500',
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
        ]);

        $result = MapProviderFactory::active()->geocode(
            $data['address'],
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null,
        );

        if (! $result) {
            return $this->respondFailed('Unable to geocode address');
        }

        return $this->respondSuccess($result->toArray());
    }

    public function reverseGeocode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
        ]);

        $result = MapProviderFactory::active()->reverseGeocode(
            (float) $data['lat'],
            (float) $data['lng'],
        );

        if (! $result) {
            return $this->respondFailed('Unable to reverse geocode');
        }

        return $this->respondSuccess($result->toArray());
    }

    public function placeDetails(Request $request): JsonResponse
    {
        $data = $request->validate([
            'place_id' => 'required|string|max:255',
        ]);

        $result = MapProviderFactory::active()->placeDetails($data['place_id']);
        if (! $result) {
            return $this->respondFailed('Unable to fetch place details');
        }

        return $this->respondSuccess($result->toArray());
    }

    public function directions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pick_lat' => 'required|numeric',
            'pick_lng' => 'required|numeric',
            'drop_lat' => 'required|numeric',
            'drop_lng' => 'required|numeric',
            'waypoints' => 'nullable|array',
            'waypoints.*.lat' => 'required_with:waypoints|numeric',
            'waypoints.*.lng' => 'required_with:waypoints|numeric',
        ]);

        $route = MapProviderFactory::active()->directions(
            (float) $data['pick_lat'],
            (float) $data['pick_lng'],
            (float) $data['drop_lat'],
            (float) $data['drop_lng'],
            $data['waypoints'] ?? [],
        );

        if (! $route) {
            return $this->respondFailed('Unable to compute route');
        }

        return $this->respondSuccess(array_merge($route->toArray(), [
            'provider' => MapProviderFactory::activeKey(),
            'success' => true,
            'message' => 'success',
        ]));
    }
}
