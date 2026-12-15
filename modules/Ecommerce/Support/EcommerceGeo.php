<?php

namespace Modules\Ecommerce\Support;

class EcommerceGeo
{
    public static function haversineSql(string $latColumn = 'latitude', string $lngColumn = 'longitude'): string
    {
        return "(6371 * acos(cos(radians(?)) * cos(radians({$latColumn})) * cos(radians({$lngColumn}) - radians(?)) + sin(radians(?)) * sin(radians({$latColumn}))))";
    }

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        if (function_exists('distance_between_two_coordinates')) {
            return (float) distance_between_two_coordinates($lat1, $lng1, $lat2, $lng2, 'K');
        }

        $earthRadius = 6371;
        $latFrom = deg2rad($lat1);
        $latTo = deg2rad($lat2);
        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);

        $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lngDelta / 2), 2)));

        return round($earthRadius * $angle, 2);
    }

    public static function estimateDeliveryMinutes(float $distanceKm, int $preparationMinutes): int
    {
        return (int) max(0, $preparationMinutes + (int) ceil($distanceKm * 3));
    }
}
