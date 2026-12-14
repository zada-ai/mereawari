<?php

namespace Modules\Grocery\Services;

use App\Models\Admin\Driver;

/**
 * @group Grocery-Service-Driver-Profile-Enrichment
 *
 * Adds grocery-delivery eligibility and COD status fields to a driver profile payload.
 */
class GroceryDriverProfileEnrichment
{
    public function __construct(private readonly GroceryDriverEligibilityService $eligibility)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function forDriver(Driver $driver): array
    {
        if ((int) get_settings('grocery-delivery-addon') !== 1) {
            return [];
        }

        $vehicleTypeId = (string) ($driver->vehicle_type ?: '');
        if ($driver->driverVehicleTypeDetail()->exists()) {
            $signed = $driver->driverVehicleTypeDetail()->where('signed_vehicle', true)->first();
            if ($signed) {
                $vehicleTypeId = (string) $signed->vehicle_type;
            }
        }

        return [
            'accepts_grocery_delivery' => (bool) $driver->accepts_grocery_delivery,
            'grocery_delivery_eligible' => $this->eligibility->isVehicleTypeEligible($vehicleTypeId)
                && in_array(strtolower((string) $driver->transport_type), ['delivery', 'both'], true),
            'grocery_show_on_driver_app' => (int) get_settings('grocery_show_on_driver_app') === 1,
            'grocery_cod' => app(GroceryCodLedgerService::class)->status((int) $driver->id),
        ];
    }
}
