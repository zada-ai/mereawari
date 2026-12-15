<?php

namespace Modules\Ecommerce\Http\Controllers\Api\Concerns;

use Illuminate\Http\Request;
use Modules\Ecommerce\Services\EcommerceLocationService;

/**
 * @group Ecommerce-Api-Customer-Zone
 *
 * Resolves the customer's delivery location to a service zone for browse and cart endpoints.
 */
trait ResolvesCustomerZone
{
    /** @return array{location: ?array{lat: float, lng: float, address: ?string}, zone_id: ?string, serviceable: bool, location_required: bool} */
    protected function customerZone(Request $request): array
    {
        $locations = app(EcommerceLocationService::class);
        $location = $locations->resolve($request);
        $zoneId = $location ? $locations->zoneId($location) : null;

        return [
            'location' => $location,
            'zone_id' => $zoneId,
            'serviceable' => $zoneId !== null,
            'location_required' => $location === null,
        ];
    }

    /** Browse responses say why they may be empty, so apps can prompt for a location or explain the gap. */
    protected function zoneMeta(array $zone): array
    {
        return ['serviceable' => $zone['serviceable'], 'location_required' => $zone['location_required']];
    }
}
