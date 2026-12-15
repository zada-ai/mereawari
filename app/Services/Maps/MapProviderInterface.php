<?php

namespace App\Services\Maps;

use App\Services\Maps\DTO\MapClientConfig;
use App\Services\Maps\DTO\MatrixResult;
use App\Services\Maps\DTO\PlaceResult;
use App\Services\Maps\DTO\PlaceSuggestion;
use App\Services\Maps\DTO\RouteResult;

interface MapProviderInterface
{
    public function key(): string;

    public function geocode(string $address, ?float $biasLat = null, ?float $biasLng = null): ?PlaceResult;

    public function reverseGeocode(float $lat, float $lng): ?PlaceResult;

    /**
     * @return list<PlaceSuggestion>
     */
    public function autocomplete(
        string $query,
        ?float $biasLat = null,
        ?float $biasLng = null,
        ?string $countryCode = null
    ): array;

    public function placeDetails(string $placeId): ?PlaceResult;

    /**
     * @param  list<array{lat:float,lng:float}>  $waypoints
     */
    public function directions(
        float $originLat,
        float $originLng,
        float $destLat,
        float $destLng,
        array $waypoints = []
    ): ?RouteResult;

    public function distanceMatrix(
        float $originLat,
        float $originLng,
        float $destLat,
        float $destLng,
        bool $traffic = false
    ): ?MatrixResult;

    public function clientConfig(): MapClientConfig;
}
