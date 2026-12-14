<?php

namespace Modules\Pharmacy\Services;

use App\Models\Admin\Driver;

/**
 * @group Pharmacy-Service-Driver-Profile-Enrichment
 *
 * Adds pharmacy-delivery eligibility and COD status fields to a driver profile payload.
 */
class PharmacyDriverProfileEnrichment
{
    public function __construct(private readonly PharmacyDriverEligibilityService $eligibility)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function forDriver(Driver $driver): array
    {
        if ((int) get_settings('pharmacy-delivery-addon') !== 1) {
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
            'accepts_pharmacy_delivery' => (bool) $driver->accepts_pharmacy_delivery,
            'pharmacy_delivery_eligible' => $this->eligibility->isVehicleTypeEligible($vehicleTypeId)
                && in_array(strtolower((string) $driver->transport_type), ['delivery', 'both'], true),
            'pharmacy_show_on_driver_app' => (int) get_settings('pharmacy_show_on_driver_app') === 1,
            'pharmacy_cod' => app(PharmacyCodLedgerService::class)->status((int) $driver->id),
        ];
    }
}
