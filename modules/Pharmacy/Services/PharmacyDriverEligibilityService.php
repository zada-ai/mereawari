<?php

namespace Modules\Pharmacy\Services;

use App\Models\Admin\Driver;
use App\Models\Admin\VehicleType;
use App\Models\Admin\Zone;
use App\Models\Admin\ZoneType;
use Modules\Pharmacy\Models\PharmacyDeliveryVehicleType;

/**
 * @group Pharmacy-Service-Driver-Eligibility
 *
 * Rules for which drivers may take pharmacy deliveries, plus zone-type resolution.
 */
class PharmacyDriverEligibilityService
{
    /**
     * Vehicle type IDs configured as eligible for pharmacy delivery.
     *
     * @return list<int>
     */
    public function eligibleVehicleTypeIds(): array
    {
        return PharmacyDeliveryVehicleType::query()
            ->pluck('vehicle_type_id')
            ->values()
            ->all();
    }

    /**
     * Replace the admin-configured list of vehicle types allowed for pharmacy delivery.
     *
     * @param  array<int|string>  $vehicleTypeIds
     */
    public function syncEligibleVehicleTypes(array $vehicleTypeIds): void
    {
        $ids = collect($vehicleTypeIds)
            ->filter(fn ($id) => is_string($id) ? $id !== '' : (int) $id > 0)
            ->unique()
            ->values();

        PharmacyDeliveryVehicleType::query()->delete();

        foreach ($ids as $vehicleTypeId) {
            PharmacyDeliveryVehicleType::query()->create([
                'vehicle_type_id' => $vehicleTypeId,
            ]);
        }
    }

    /**
     * Whether a vehicle type is allowed (empty config = all types allowed).
     */
    public function isVehicleTypeEligible(?string $vehicleTypeId): bool
    {
        if (! $vehicleTypeId) {
            return false;
        }

        $eligible = $this->eligibleVehicleTypeIds();

        if ($eligible === []) {
            return true;
        }

        return in_array($vehicleTypeId, $eligible, true);
    }

    private function signedVehicleTypeId(Driver $driver): string
    {
        $vehicleTypeId = (string) ($driver->vehicle_type ?: '');

        if ($driver->driverVehicleTypeDetail()->exists()) {
            $signed = $driver->driverVehicleTypeDetail()
                ->where('signed_vehicle', true)
                ->first();

            if ($signed) {
                $vehicleTypeId = (string) $signed->vehicle_type;
            }
        }

        return $vehicleTypeId;
    }

    public function isDriverEligible(Driver $driver): bool
    {
        if (! $driver->active || ! $driver->approve) {
            return false;
        }

        if (! in_array(strtolower((string) $driver->transport_type), ['delivery', 'both'], true)) {
            return false;
        }

        if (! $driver->accepts_pharmacy_delivery) {
            return false;
        }

        if ((int) get_settings('pharmacy_show_on_driver_app') !== 1) {
            return false;
        }

        return $this->isVehicleTypeEligible($this->signedVehicleTypeId($driver));
    }

    public function isDriverEligibleForManualAssignment(Driver $driver): bool
    {
        if (! $driver->active || ! $driver->approve) {
            return false;
        }

        if (! in_array(strtolower((string) $driver->transport_type), ['delivery', 'both'], true)) {
            return false;
        }

        if (! $driver->accepts_pharmacy_delivery) {
            return false;
        }

        return $this->isVehicleTypeEligible($this->signedVehicleTypeId($driver));
    }

    /** Resolve the preferred ZoneType (delivery/both) for creating a pharmacy trip in a zone. */
    public function resolveZoneTypeForStore(int $zoneId): ?ZoneType
    {
        return ZoneType::query()
            ->where('zone_id', $zoneId)
            ->where('active', 1)
            ->whereIn('transport_type', ['delivery', 'both'])
            ->orderBy('order_number')
            ->first();
    }

    /**
     * @param  array<int, string>  $serviceLocationIds
     * @return array<int, array{id: string, name: string, delivery_enabled: bool}>
     */
    public function zonesWithDeliveryStatus(array $serviceLocationIds): array
    {
        return Zone::query()
            ->where('active', true)
            ->whereIn('service_location_id', $serviceLocationIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Zone $zone) => [
                'id' => $zone->id,
                'name' => $zone->name,
                'delivery_enabled' => ZoneType::query()
                    ->where('zone_id', $zone->id)
                    ->where('active', 1)
                    ->whereIn('transport_type', ['delivery', 'both'])
                    ->exists(),
            ])
            ->all();
    }

    /**
     * Create the minimal ZoneType (+ zero-priced ZoneTypePrice) rows this zone needs for
     * pharmacy orders to be dispatchable — one per pharmacy-eligible vehicle type (or every
     * active vehicle type, when eligibility isn't restricted). Skips vehicle types that
     * already have an active delivery/both ZoneType here, so it's safe to call more than
     * once. Pharmacy's own delivery fee is store-level and never reads these rows — they
     * only exist to satisfy the trip-creation flow's ZoneType requirement (mirrors Food's
     * approach).
     *
     * @return int number of ZoneType rows created
     */
    public function provisionZoneDelivery(Zone $zone): int
    {
        $eligibleIds = $this->eligibleVehicleTypeIds();

        $vehicleTypeIds = $eligibleIds !== []
            ? $eligibleIds
            : VehicleType::query()->where('active', true)->pluck('id')->all();

        if ($vehicleTypeIds === []) {
            return 0;
        }

        $existingTypeIds = ZoneType::query()
            ->where('zone_id', $zone->id)
            ->where('active', 1)
            ->whereIn('transport_type', ['delivery', 'both'])
            ->pluck('type_id')
            ->all();

        $toCreate = array_diff($vehicleTypeIds, $existingTypeIds);
        $created = 0;

        foreach ($toCreate as $vehicleTypeId) {
            $zoneType = $zone->zoneType()->create([
                'type_id' => $vehicleTypeId,
                'transport_type' => 'delivery',
                'payment_type' => 'cash',
                'order_number' => 1,
                'bill_status' => true,
                'active' => 1,
            ]);

            $zoneType->zoneTypePrice()->create([
                'base_price' => 0,
                'base_distance' => 0,
                'price_per_distance' => 0,
                'outstation_base_distance' => 0,
            ]);

            $created++;
        }

        return $created;
    }

    public function pharmacyDriverSearchRadiusKm(): float
    {
        $radius = get_settings('pharmacy_driver_search_radius_km');

        if ($radius !== null && $radius !== '') {
            return max((float) $radius, 0.5);
        }

        return max((float) (get_settings('driver_search_radius') ?: 30), 0.5);
    }
}
