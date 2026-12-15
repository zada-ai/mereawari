<?php

namespace App\Services\Maps\DTO;

class MatrixResult
{
    public function __construct(
        public readonly ?float $distanceMeters = null,
        public readonly ?int $durationSeconds = null,
        public readonly ?string $encodedPolyline = null,
        public readonly ?object $legacyGoogleResponse = null,
        public readonly array $raw = [],
    ) {}

    public function toLegacyArray(): array
    {
        $meters = (float) ($this->distanceMeters ?? 0);
        $secs = (int) ($this->durationSeconds ?? 0);

        return [
            'distance_in_meters' => $meters,
            'distance_in_km' => (float) number_format($meters / 1000, 1),
            'distance_in_miles' => (float) number_format($meters / 1609.344, 1),
            'duration_in_mins' => (int) number_format($secs / 60),
            'duration_in_secs' => $secs,
            'direction' => $this->encodedPolyline,
        ];
    }
}
