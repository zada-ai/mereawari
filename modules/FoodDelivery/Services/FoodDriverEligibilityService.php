<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Admin\Driver;
use App\Models\Admin\VehicleType;
use App\Models\Admin\Zone;
use App\Models\Admin\ZoneType;
use Modules\FoodDelivery\Models\FoodDeliveryVehicleType;

/**
 * Rules for which drivers / vehicle types may take food deliveries, plus zone-type resolution.
 */
class FoodDriverEligibilityService
{
    /**
     * Vehicle type IDs configured as eligible for food delivery.
     *
     * @return list<int>
     */
    public function eligibleVehicleTypeIds(): array
    {
        return FoodDeliveryVehicleType::query()
            ->pluck('vehicle_type_id')
            ->values()
            ->all();
    }

    /**
     * Replace the admin-configured list of vehicle types allowed for food delivery.
     *
     * @param  array<int|string>  $vehicleTypeIds
     */
    public function syncEligibleVehicleTypes(array $vehicleTypeIds): void
    {
        $ids = collect($vehicleTypeIds)
            ->filter(fn ($id) => is_string($id) ? $id !== '' : (int) $id > 0)
            ->unique()
            ->values();

        FoodDeliveryVehicleType::query()->delete();

        foreach ($ids as $vehicleTypeId) {
            FoodDeliveryVehicleType::query()->create([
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

    /**
     * Full auto-matching eligibility: active, delivery/both, opted in, app enabled, vehicle type.
     */
    public function isDriverEligible(Driver $driver): bool
    {
        if (! $driver->active || ! $driver->approve) {
            return false;
        }

        if (! in_array(strtolower((string) $driver->transport_type), ['delivery', 'both'], true)) {
            return false;
        }

        if (! $driver->accepts_food_delivery) {
            return false;
        }

        if ((int) get_settings('food_show_on_driver_app') !== 1) {
            return false;
        }

        $vehicleTypeId = (string) ($driver->vehicle_type ?: '');

        if ($driver->driverVehicleTypeDetail()->exists()) {
            $signed = $driver->driverVehicleTypeDetail()
                ->where('signed_vehicle', true)
                ->first();

            if ($signed) {
                $vehicleTypeId = (string) $signed->vehicle_type;
            }
        }

        return $this->isVehicleTypeEligible($vehicleTypeId);
    }

    /**
     * Admin manual assignment — does not require food_show_on_driver_app.
     */
    public function isDriverEligibleForManualAssignment(Driver $driver): bool
    {
        if (! $driver->active || ! $driver->approve) {
            return false;
        }

        if (! in_array(strtolower((string) $driver->transport_type), ['delivery', 'both'], true)) {
            return false;
        }

        if (! $driver->accepts_food_delivery) {
            return false;
        }

        $vehicleTypeId = (string) ($driver->vehicle_type ?: '');

        if ($driver->driverVehicleTypeDetail()->exists()) {
            $signed = $driver->driverVehicleTypeDetail()
                ->where('signed_vehicle', true)
                ->first();

            if ($signed) {
                $vehicleTypeId = (string) $signed->vehicle_type;
            }
        }

        return $this->isVehicleTypeEligible($vehicleTypeId);
    }

    /**
     * Resolve the preferred ZoneType (delivery/both) for creating a food trip in a zone.
     */
    public function resolveZoneTypeForStore(int $zoneId): ?ZoneType
    {
        $eligibleTypeIds = $this->eligibleVehicleTypeIds();

        $baseQuery = ZoneType::query()
            ->where('zone_id', $zoneId)
            ->where('active', 1)
            ->whereIn('transport_type', ['delivery', 'both']);

        if ($eligibleTypeIds !== []) {
            $matched = (clone $baseQuery)
                ->whereIn('type_id', $eligibleTypeIds)
                ->orderBy('order_number')
                ->first();

            if ($matched) {
                return $matched;
            }
        }

        return $baseQuery->orderBy('order_number')->first();
    }

    /**
     * Zones (scoped to the given service-location ids) with whether they already have an
     * active delivery/both ZoneType — i.e. whether food orders there can be dispatched
     * to a driver at all. Used by the "Delivery zones" panel in Food Delivery settings.
     *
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
     * food orders to be dispatchable — one per food-eligible vehicle type (or every active
     * vehicle type, when eligibility isn't restricted). Skips vehicle types that already
     * have an active delivery/both ZoneType here, so it's safe to call more than once.
     * Food's own delivery fee is store-level and never reads these rows — they only exist
     * to satisfy FoodTripService::createTripForOrder()'s ZoneType requirement.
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

        if ($created > 0 && $zone->default_vehicle_type_for_delivery === null) {
            $zone->update(['default_vehicle_type_for_delivery' => $vehicleTypeIds[0]]);
        }

        return $created;
    }

    /**
     * Driver search radius in km for food matching (falls back to taxi driver_search_radius).
     */
    public function foodDriverSearchRadiusKm(): float
    {
        $radius = get_settings('food_driver_search_radius_km');

        if ($radius !== null && $radius !== '') {
            return max((float) $radius, 0.5);
        }

        return max((float) (get_settings('driver_search_radius') ?: 30), 0.5);
    }
}
