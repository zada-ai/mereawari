<?php

namespace Modules\FoodDelivery\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * @group Food-Service-Location-Session
 *
 * Persist and resolve customer delivery location for API / user-web (session + headers).
 */
class LocationSessionService
{
    public const SESSION_KEY = 'food_delivery_location';

    /**
     * Store delivery location in session and return the normalized payload.
     *
     * @param  array{lat: float|int|string, lng: float|int|string, address?: ?string, place_id?: ?string}  $location
     */
    public function save(array $location): array
    {
        $payload = [
            'lat' => (float) $location['lat'],
            'lng' => (float) $location['lng'],
            'address' => $location['address'] ?? null,
            'place_id' => $location['place_id'] ?? null,
        ];

        session([self::SESSION_KEY => $payload]);

        return $payload;
    }

    /**
     * Read location from session, or null if missing/invalid.
     *
     * @return array{lat: float, lng: float, address?: ?string, place_id?: ?string}|null
     */
    public function get(): ?array
    {
        $location = session(self::SESSION_KEY);

        if (! is_array($location) || ! isset($location['lat'], $location['lng'])) {
            return null;
        }

        return [
            'lat' => (float) $location['lat'],
            'lng' => (float) $location['lng'],
            'address' => $location['address'] ?? null,
            'place_id' => $location['place_id'] ?? null,
        ];
    }

    /**
     * Resolve location or throw when none is available.
     *
     * @return array{lat: float, lng: float, address?: ?string, place_id?: ?string}
     */
    public function requireLocation(?Request $request = null): array
    {
        $location = $this->resolve($request);

        if ($location === null) {
            throw ValidationException::withMessages([
                'location' => 'Delivery location is required. Set lat/lng via POST /api/v1/food/location or X-Food-Lat / X-Food-Lng headers.',
            ]);
        }

        return $location;
    }

    /**
     * Prefer request headers/query coords; otherwise fall back to session.
     *
     * @return array{lat: float, lng: float, address?: ?string, place_id?: ?string}|null
     */
    public function resolve(?Request $request = null): ?array
    {
        $request ??= request();

        $lat = $request->header('X-Food-Lat', $request->query('lat'));
        $lng = $request->header('X-Food-Lng', $request->query('lng'));

        if ($lat !== null && $lng !== null && $lat !== '' && $lng !== '') {
            return [
                'lat' => (float) $lat,
                'lng' => (float) $lng,
                'address' => $request->query('address'),
                'place_id' => $request->query('place_id'),
            ];
        }

        return $this->get();
    }

    /**
     * Clear the stored delivery location from session.
     */
    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }
}
