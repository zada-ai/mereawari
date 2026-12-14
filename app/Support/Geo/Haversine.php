<?php

namespace App\Support\Geo;

use InvalidArgumentException;

/**
 * Great-circle distance in SQL with BOUND parameters.
 *
 * Never interpolate a request value into SQL. Use:
 *
 *   $sql = Haversine::sql('pick_lat', 'pick_lng');          // contains three "?" placeholders
 *   $q->selectRaw("$sql AS distance", Haversine::bindings($lat, $lng))
 *     ->whereRaw("$sql < ?", [...Haversine::bindings($lat, $lng), $radius]);
 *
 * $latColumn / $lngColumn are code constants, never user input.
 */
class Haversine
{
    public const EARTH_RADIUS_KM = 6371;

    public static function sql(string $latColumn, string $lngColumn): string
    {
        foreach ([$latColumn, $lngColumn] as $column) {
            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $column)) {
                throw new InvalidArgumentException('Invalid SQL column name');
            }
        }

        return '(' . self::EARTH_RADIUS_KM . " * acos(cos(radians(?)) * cos(radians({$latColumn})) * cos(radians({$lngColumn}) - radians(?)) + sin(radians(?)) * sin(radians({$latColumn}))))";
    }

    /** Bindings for one sql() expression, in placeholder order. */
    public static function bindings(mixed $lat, mixed $lng): array
    {
        $lat = self::coordinate($lat, 90, 'latitude');
        $lng = self::coordinate($lng, 180, 'longitude');

        return [$lat, $lng, $lat];
    }

    /**
     * @throws InvalidArgumentException when the value is not a plain in-range decimal number
     */
    public static function coordinate(mixed $value, float $limit, string $name = 'coordinate'): float
    {
        $plain = is_int($value) || is_float($value)
            || (is_string($value) && preg_match('/^-?\d{1,3}(\.\d{1,15})?$/', $value));

        if (! $plain || ! is_finite((float) $value) || abs((float) $value) > $limit) {
            throw new InvalidArgumentException("Invalid {$name}");
        }

        return (float) $value;
    }
}
