<?php

namespace App\Services\Maps;

use App\Services\Maps\Providers\GoogleMapProvider;
use App\Services\Maps\Providers\MapboxMapProvider;
use App\Services\Maps\Providers\OsmMapProvider;
use Illuminate\Support\Facades\Cache;

class MapProviderFactory
{
    public const GOOGLE = 'google_map';

    public const OSM = 'open_street_map';

    public const MAPBOX = 'mapbox';

    public static function activeKey(): string
    {
        $key = (string) (get_map_settings('map_type') ?: self::GOOGLE);

        return match ($key) {
            self::OSM, self::MAPBOX, self::GOOGLE => $key,
            default => self::GOOGLE,
        };
    }

    public static function active(): MapProviderInterface
    {
        return self::make(self::activeKey());
    }

    public static function make(?string $provider = null): MapProviderInterface
    {
        $provider = $provider ?: self::activeKey();

        return match ($provider) {
            self::OSM => app(OsmMapProvider::class),
            self::MAPBOX => app(MapboxMapProvider::class),
            default => app(GoogleMapProvider::class),
        };
    }

    public static function clearCache(): void
    {
        Cache::forget('map_provider_client_config_v1');
    }

    public static function usesRoadRouting(): bool
    {
        return in_array(self::activeKey(), [self::GOOGLE, self::OSM, self::MAPBOX], true);
    }

    public static function isOsmFamily(): bool
    {
        return self::activeKey() === self::OSM;
    }
}
