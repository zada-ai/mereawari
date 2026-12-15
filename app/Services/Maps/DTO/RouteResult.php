<?php

namespace App\Services\Maps\DTO;

class RouteResult
{
    public function __construct(
        public readonly ?float $distanceMeters = null,
        public readonly ?int $durationSeconds = null,
        public readonly ?string $encodedPolyline = null,
        public readonly array $raw = [],
    ) {}

    public function distanceKm(): ?float
    {
        return $this->distanceMeters === null
            ? null
            : round($this->distanceMeters / 1000, 1);
    }

    public function distanceMiles(): ?float
    {
        return $this->distanceMeters === null
            ? null
            : round($this->distanceMeters / 1609.344, 1);
    }

    public function durationMinutes(): ?int
    {
        return $this->durationSeconds === null
            ? null
            : (int) round($this->durationSeconds / 60);
    }

    public function toArray(): array
    {
        return [
            'distance_in_meters' => $this->distanceMeters,
            'distance_in_km' => $this->distanceKm(),
            'distance_in_miles' => $this->distanceMiles(),
            'duration_in_secs' => $this->durationSeconds,
            'duration_in_mins' => $this->durationMinutes(),
            'direction' => $this->encodedPolyline,
            'points' => $this->encodedPolyline,
        ];
    }
}
