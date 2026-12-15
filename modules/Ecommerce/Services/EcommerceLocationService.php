<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * @group Ecommerce-Service-Location
 *
 * The customer's delivery location for browsing and carts, taken from request headers / query
 * (stateless apps) or the session, and resolved to the service zone that decides which sellers
 * are visible.
 */
class EcommerceLocationService
{
    public const SESSION_KEY = 'ecommerce_delivery_location';

    public function __construct(private readonly EcommerceZoneResolver $zones)
    {
    }

    /**
     * @param  array{lat: float|int|string, lng: float|int|string, address?: ?string}  $location
     * @return array{lat: float, lng: float, address: ?string}
     */
    public function save(array $location): array
    {
        $payload = [
            'lat' => (float) $location['lat'],
            'lng' => (float) $location['lng'],
            'address' => $location['address'] ?? null,
        ];
        session([self::SESSION_KEY => $payload]);

        return $payload;
    }

    /** @return array{lat: float, lng: float, address: ?string}|null */
    public function resolve(?Request $request = null): ?array
    {
        $request ??= request();

        $lat = $request->header('X-Ecommerce-Lat', $request->query('lat'));
        $lng = $request->header('X-Ecommerce-Lng', $request->query('lng'));
        if ($lat !== null && $lng !== null && $lat !== '' && $lng !== '' && is_numeric($lat) && is_numeric($lng)) {
            return ['lat' => (float) $lat, 'lng' => (float) $lng, 'address' => $request->query('address')];
        }

        $saved = session(self::SESSION_KEY);
        if (is_array($saved) && isset($saved['lat'], $saved['lng'])) {
            return ['lat' => (float) $saved['lat'], 'lng' => (float) $saved['lng'], 'address' => $saved['address'] ?? null];
        }

        return null;
    }

    /**
     * @return array{lat: float, lng: float, address: ?string}
     *
     * @throws ValidationException
     */
    public function require(?Request $request = null): array
    {
        return $this->resolve($request) ?? throw ValidationException::withMessages([
            'location' => 'Delivery location is required. Send X-Ecommerce-Lat / X-Ecommerce-Lng headers or POST /api/v1/ecommerce/location.',
        ]);
    }

    /** Zone id for a location, or null when it is outside every service zone. */
    public function zoneId(array $location): ?string
    {
        return $this->zones->zoneIdFor((float) $location['lat'], (float) $location['lng']);
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }
}
