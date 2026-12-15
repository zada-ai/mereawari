<?php

namespace Modules\Courier\Services;

/**
 * @group Courier-Service-Zone
 *
 * Maps a coordinate to the service zone that contains it, using the platform's spatial zone
 * lookup. Kept behind its own class so callers (and tests) do not depend on spatial SQL.
 */
class CourierZoneResolver
{
    public function zoneIdFor(float $lat, float $lng): ?string
    {
        $zone = find_zone($lat, $lng);

        return $zone?->id;
    }
}
