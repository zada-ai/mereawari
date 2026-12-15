<?php

namespace Modules\Ecommerce\Services;

/**
 * @group Ecommerce-Service-Zone
 *
 * Maps a coordinate to the service zone that contains it (the platform's spatial lookup).
 * Kept behind its own class so callers and tests do not depend on spatial SQL.
 */
class EcommerceZoneResolver
{
    public function zoneIdFor(float $lat, float $lng): ?string
    {
        $zone = find_zone($lat, $lng);

        return $zone?->id;
    }
}
