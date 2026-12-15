<?php

namespace Modules\Courier\Services;

use App\Models\Admin\Driver;
use App\Models\Request\Request;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Models\CourierDeliveryVehicleType;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Driver-Eligibility
 *
 * Which drivers may see/claim courier jobs, and how many they may hold.
 */
class CourierDriverEligibilityService
{
    public function __construct(private readonly CourierSettingsService $settings)
    {
    }

    /** @return list<string> */
    public function eligibleVehicleTypeIds(): array
    {
        return CourierDeliveryVehicleType::query()->pluck('vehicle_type_id')->values()->all();
    }

    /** Empty allowlist = every vehicle type allowed. */
    public function isVehicleTypeEligible(?string $vehicleTypeId): bool
    {
        if (! $vehicleTypeId) {
            return false;
        }

        $eligible = $this->eligibleVehicleTypeIds();

        return $eligible === [] || in_array($vehicleTypeId, $eligible, true);
    }

    public function isDriverEligible(Driver $driver): bool
    {
        if (! $driver->active || ! $driver->approve) {
            return false;
        }

        if (! in_array(strtolower((string) $driver->transport_type), ['delivery', 'both'], true)) {
            return false;
        }

        if (! $driver->accepts_courier_delivery) {
            return false;
        }

        if ((int) get_settings('courier_show_on_driver_app') !== 1) {
            return false;
        }

        return $this->isVehicleTypeEligible($this->signedVehicleTypeId($driver));
    }

    /** Courier jobs the driver currently holds (claimed, not finished). */
    public function activeJobCount(Driver $driver): int
    {
        return CourierOrder::query()
            ->where('claimed_by_driver_id', $driver->id)
            ->whereIn('status', [CourierOrderStatus::Assigned->value, CourierOrderStatus::InProgress->value])
            ->count();
    }

    public function hasCapacity(Driver $driver): bool
    {
        return $this->activeJobCount($driver) < $this->settings->maxActiveJobsPerDriver();
    }

    /** A taxi passenger is in the car: no new courier work may be taken until the trip ends. */
    public function hasPassengerOnBoard(Driver $driver): bool
    {
        return Request::query()
            ->where('driver_id', $driver->id)
            ->where('transport_type', 'taxi')
            ->where('is_trip_start', 1)
            ->where('is_completed', 0)
            ->where('is_cancelled', 0)
            ->exists();
    }

    private function signedVehicleTypeId(Driver $driver): string
    {
        $vehicleTypeId = (string) ($driver->vehicle_type ?: '');

        if ($driver->driverVehicleTypeDetail()->exists()) {
            $signed = $driver->driverVehicleTypeDetail()->where('signed_vehicle', true)->first();

            if ($signed) {
                $vehicleTypeId = (string) $signed->vehicle_type;
            }
        }

        return $vehicleTypeId;
    }
}
