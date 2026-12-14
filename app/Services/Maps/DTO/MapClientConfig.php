<?php

namespace App\Services\Maps\DTO;

class MapClientConfig
{
    public function __construct(
        public readonly string $provider,
        public readonly ?string $googleMapKey = null,
        public readonly ?string $mapboxPublicKey = null,
        public readonly ?string $tileUrlTemplate = null,
        public readonly ?string $tileAttribution = null,
        public readonly ?string $mapboxStyleUrl = null,
        public readonly array $capabilities = [],
        public readonly array $osmTileSettings = [],
    ) {}

    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'map_type' => $this->provider,
            'google_map_key' => $this->googleMapKey,
            'mapbox_public_key' => $this->mapboxPublicKey,
            'tile_url_template' => $this->tileUrlTemplate,
            'tile_attribution' => $this->tileAttribution,
            'mapbox_style_url' => $this->mapboxStyleUrl,
            'capabilities' => $this->capabilities,
            'osm_map_settings' => $this->osmTileSettings,
            'supports_traffic' => (bool) ($this->capabilities['supports_traffic'] ?? false),
            'supports_satellite' => (bool) ($this->capabilities['supports_satellite'] ?? false),
            'supports_street_view' => (bool) ($this->capabilities['supports_street_view'] ?? false),
            'supports_hybrid' => (bool) ($this->capabilities['supports_hybrid'] ?? false),
        ];
    }
}
