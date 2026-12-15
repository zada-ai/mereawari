<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Admin\Driver;

/**
 * @group Food-Service-Driver-Profile-Enrichment
 *
 * Adds food-delivery eligibility and COD status fields to a driver profile payload.
 */
class FoodDriverProfileEnrichment
{
    /**
     * FoodDriverProfileEnrichment constructor.
     *
     * @param  FoodDriverEligibilityService  $eligibility
     */
    public function __construct(private readonly FoodDriverEligibilityService $eligibility)
    {
    }

    /**
     * Build food-delivery profile flags for the given driver (empty when addon is off).
     *
     * @return array<string, mixed>
     */
    public function forDriver(Driver $driver): array
    {
        if ((int) get_settings('food-delivery-addon') !== 1) {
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
            'accepts_food_delivery' => (bool) $driver->accepts_food_delivery,
            'food_delivery_eligible' => $this->eligibility->isVehicleTypeEligible($vehicleTypeId)
                && in_array(strtolower((string) $driver->transport_type), ['delivery', 'both'], true),
            'food_show_on_driver_app' => (int) get_settings('food_show_on_driver_app') === 1,
            'food_cod' => app(DriverCodEligibilityService::class)->status((int) $driver->id),
        ];
    }
}
