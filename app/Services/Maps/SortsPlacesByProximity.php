<?php

namespace App\Services\Maps;

use App\Services\Maps\DTO\PlaceSuggestion;

trait SortsPlacesByProximity
{
    /**
     * @param  list<PlaceSuggestion>  $suggestions
     * @return list<PlaceSuggestion>
     */
    protected function sortSuggestionsByProximity(
        array $suggestions,
        ?float $biasLat,
        ?float $biasLng
    ): array {
        if ($biasLat === null || $biasLng === null || $suggestions === []) {
            return array_values($suggestions);
        }

        usort($suggestions, function (PlaceSuggestion $a, PlaceSuggestion $b) use ($biasLat, $biasLng) {
            $da = $this->haversineKm($biasLat, $biasLng, $a->lat, $a->lng);
            $db = $this->haversineKm($biasLat, $biasLng, $b->lat, $b->lng);

            return $da <=> $db;
        });

        return array_values($suggestions);
    }

    protected function haversineKm(?float $lat1, ?float $lng1, ?float $lat2, ?float $lng2): float
    {
        if ($lat1 === null || $lng1 === null || $lat2 === null || $lng2 === null) {
            return PHP_FLOAT_MAX;
        }

        $earthKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earthKm * asin(min(1, sqrt($a)));
    }

    protected function normalizeCountryCode(?string $countryCode): ?string
    {
        if ($countryCode === null) {
            return null;
        }
        $code = strtolower(trim($countryCode));
        if ($code === '' || strlen($code) !== 2) {
            return null;
        }

        return $code;
    }
}
