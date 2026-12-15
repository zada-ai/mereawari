<?php

namespace App\Services\Maps\DTO;

class PlaceSuggestion
{
    public function __construct(
        public readonly string $id,
        public readonly string $description,
        public readonly ?string $primaryText = null,
        public readonly ?string $secondaryText = null,
        public readonly ?float $lat = null,
        public readonly ?float $lng = null,
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'description' => $this->description,
            'primary_text' => $this->primaryText,
            'secondary_text' => $this->secondaryText,
            'lat' => $this->lat,
            'lng' => $this->lng,
        ];
    }
}
