<?php

namespace App\Services\Maps;

use App\Services\Maps\DTO\MapClientConfig;
use Illuminate\Support\Facades\Cache;

class MapConfigRepository
{
    public function clientConfig(?string $provider = null): MapClientConfig
    {
        $provider = $provider ?: MapProviderFactory::activeKey();
        $cacheKey = 'map_provider_client_config_v1_'.$provider;

        return Cache::remember($cacheKey, 60, function () use ($provider) {
            return MapProviderFactory::make($provider)->clientConfig();
        });
    }

    public function allSettings(): array
    {
        return [
            'map_type' => MapProviderFactory::activeKey(),
            'google_map_key' => get_map_settings('google_map_key'),
            'google_map_key_for_distance_matrix' => get_map_settings('google_map_key_for_distance_matrix'),
            'mapbox_public_key' => get_map_settings('mapbox_public_key'),
            'mapbox_secret_key' => get_map_settings('mapbox_secret_key'),
            'enable_mapbox' => filter_var(get_map_settings('enable_mapbox') ?? false, FILTER_VALIDATE_BOOLEAN),
            'enable_thunderforest' => filter_var(get_map_settings('enable_thunderforest') ?? false, FILTER_VALIDATE_BOOLEAN),
            'enable_stadia' => filter_var(get_map_settings('enable_stadia') ?? false, FILTER_VALIDATE_BOOLEAN),
            'thunderforest_api_key' => get_map_settings('thunderforest_api_key'),
            'stadia_api_key' => get_map_settings('stadia_api_key'),
            'map_provider_v2_enabled' => filter_var(get_map_settings('map_provider_v2_enabled') ?? true, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    public function osmTileUrlTemplate(): array
    {
        $attribution = '&copy; OpenStreetMap';
        $template = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';

        if (filter_var(get_map_settings('enable_mapbox') ?? false, FILTER_VALIDATE_BOOLEAN)
            && filled(get_map_settings('mapbox_public_key'))) {
            $key = get_map_settings('mapbox_public_key');
            $template = "https://api.mapbox.com/styles/v1/mapbox/streets-v12/tiles/{z}/{x}/{y}?access_token={$key}";
            $attribution = '© Mapbox © OpenStreetMap';
        } elseif (filter_var(get_map_settings('enable_thunderforest') ?? false, FILTER_VALIDATE_BOOLEAN)
            && filled(get_map_settings('thunderforest_api_key'))) {
            $key = get_map_settings('thunderforest_api_key');
            $template = "https://tile.thunderforest.com/transport/{z}/{x}/{y}.png?apikey={$key}";
            $attribution = '© Thunderforest © OpenStreetMap';
        } elseif (filter_var(get_map_settings('enable_stadia') ?? false, FILTER_VALIDATE_BOOLEAN)
            && filled(get_map_settings('stadia_api_key'))) {
            $key = get_map_settings('stadia_api_key');
            $template = "https://tiles.stadiamaps.com/tiles/alidade_smooth/{z}/{x}/{y}.png?api_key={$key}";
            $attribution = '© Stadia Maps © OpenStreetMap';
        }

        return [
            'tile_url_template' => $template,
            'tile_attribution' => $attribution,
        ];
    }
}
