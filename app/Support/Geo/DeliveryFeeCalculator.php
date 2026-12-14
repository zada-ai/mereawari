<?php

namespace App\Support\Geo;

/**
 * Delivery fee for Food / Grocery / Pharmacy stores.
 *
 *  flat     -> the flat fee
 *  distance -> max(km - base_distance, 0) * per_km   (flat fee when the distance is unknown)
 *  both     -> flat fee + the distance part
 *
 * The store's own values win; empty ones fall back to the module's platform defaults
 * (`{prefix}_default_delivery_fee_*` settings). Surge is applied on top.
 */
class DeliveryFeeCalculator
{
    /**
     * @param  object  $store  has delivery_fee_type / _flat / _per_km / _base_distance
     * @param  string  $prefix  'food' | 'grocery' | 'pharmacy'
     */
    public static function forStore(object $store, string $prefix, ?float $distanceKm): float
    {
        $type = $store->delivery_fee_type ?: get_settings($prefix.'_default_delivery_fee_type') ?: 'flat';

        $flat = (float) ($store->delivery_fee_flat ?: get_settings($prefix.'_default_delivery_fee_flat') ?: 0);
        $perKm = (float) ($store->delivery_fee_per_km ?: get_settings($prefix.'_default_delivery_fee_per_km') ?: 0);
        $base = $store->delivery_fee_base_distance;
        $base = (float) (($base === null || $base === '') ? (get_settings($prefix.'_default_delivery_fee_base_distance') ?: 0) : $base);

        $fee = self::compute((string) $type, $flat, $perKm, $base, $distanceKm);

        $surgeOn = (int) (get_settings($prefix.'_delivery_fee_surge_enabled') ?: 0) === 1;
        $multiplier = (float) (get_settings($prefix.'_delivery_fee_surge_multiplier') ?: 1);

        return $surgeOn && $multiplier > 0 ? round($fee * $multiplier, 2) : $fee;
    }

    /** Distance between the store and the delivery point, or null when either is unknown. */
    public static function distanceBetween(?float $storeLat, ?float $storeLng, ?float $lat, ?float $lng): ?float
    {
        if ($storeLat === null || $storeLng === null || $lat === null || $lng === null) {
            return null;
        }
        // 0,0 is the "no location" placeholder the checkout services fall back to.
        if (abs($lat) < 0.0001 && abs($lng) < 0.0001) {
            return null;
        }

        $dLat = deg2rad($lat - $storeLat);
        $dLng = deg2rad($lng - $storeLng);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($storeLat)) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;

        return Haversine::EARTH_RADIUS_KM * 2 * asin(min(1.0, sqrt($a)));
    }

    public static function compute(string $type, float $flat, float $perKm, float $baseKm, ?float $distanceKm): float
    {
        $distancePart = $distanceKm === null ? 0.0 : max($distanceKm - $baseKm, 0) * $perKm;

        $fee = match ($type) {
            'distance' => $distanceKm === null ? $flat : $distancePart,
            'both' => $flat + $distancePart,
            default => $flat,
        };

        return round($fee, 2);
    }
}
