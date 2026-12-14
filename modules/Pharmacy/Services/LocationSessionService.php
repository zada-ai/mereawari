<?php

namespace Modules\Pharmacy\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * @group Pharmacy-Service-Location-Session
 *
 * Persist and resolve customer delivery location for the API (session + headers).
 */
class LocationSessionService
{
    public const SESSION_KEY = 'pharmacy_delivery_location';

    /**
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
     * @return array{lat: float, lng: float, address?: ?string, place_id?: ?string}
     */
    public function requireLocation(?Request $request = null): array
    {
        $location = $this->resolve($request);

        if ($location === null) {
            throw ValidationException::withMessages([
                'location' => 'Delivery location is required. Set lat/lng via POST /api/v1/pharmacy/location or X-Pharmacy-Lat / X-Pharmacy-Lng headers.',
            ]);
        }

        return $location;
    }

    /**
     * @return array{lat: float, lng: float, address?: ?string, place_id?: ?string}|null
     */
    public function resolve(?Request $request = null): ?array
    {
        $request ??= request();

        $lat = $request->header('X-Pharmacy-Lat', $request->query('lat'));
        $lng = $request->header('X-Pharmacy-Lng', $request->query('lng'));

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

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }
}
