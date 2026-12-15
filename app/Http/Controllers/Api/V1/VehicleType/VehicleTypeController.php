<?php

namespace App\Http\Controllers\Api\V1\VehicleType;

use Carbon\Carbon;
use App\Models\User;
use App\Events\Event;
use App\Models\Admin\Driver;
use Illuminate\Http\Request;
use App\Models\Admin\VehicleType;
use Illuminate\Support\Facades\DB;
use App\Models\Admin\ServiceLocation;
use App\Http\Controllers\ApiController;
use App\Jobs\Notifications\PhpToNodeJob;
use App\Base\Constants\Masters\DateOptions;
use App\Transformers\User\ZoneTypeTransformer;
use App\Http\Controllers\Api\V1\BaseController;
use App\Transformers\User\ZoneTypeTransformerOld;
use App\Http\Requests\Admin\VehicleTypes\CreateVehicleTypeRequest;
use Log;
use Config;
use App\Models\Admin\SubVehicleType;

/**
 * @group Vehicle Management
 *
 * APIs for Vehicle-Types
 */
class VehicleTypeController extends BaseController
{
    /**
     * The VehicleType model instance.
     *
     * @var \App\Models\Admin\VehicleType
     */
    protected $vehicle_type;


    /**
     * VehicleTypeController constructor.
     *
     * @param \App\Models\Admin\VehicleType $vehicle_type
     */
    public function __construct(VehicleType $vehicle_type)
    {
        $this->vehicle_type = $vehicle_type;
    }


    /**
    * Get Vehcile Types by Service location
    * @urlParam service_location_id required string service location's id
    * @response {"success":true,"message":"success","data":[{"id":"9ea6f9a0-6fd2-4962-9d81-645e6301096f","name":"Mini","icon":null,"capacity":4,"is_accept_share_ride":0,"active":1,"created_at":"2020-02-13 09:06:39","updated_at":"2020-02-13 09:06:39","deleted_at":null}]}
    */
    public function getVehicleTypesByServiceLocation(ServiceLocation $service_location)
    {
        $taxiEnabled = (int) get_settings('taxi-delivery-addon') === 1;
        $foodEligibleVehicleTypeIds = $this->foodDeliveryEligibleVehicleTypeIds();

        // Taxi disabled + nothing marked food-eligible yet = nothing to offer. Short-circuit
        // rather than let an empty inner where() fall through to an unintended "match all".
        if (! $taxiEnabled && empty($foodEligibleVehicleTypeIds)) {
            return $this->respondSuccess(collect());
        }

    $response = $this->vehicle_type
    ->where('active', true)
    ->where(function ($query) use ($service_location, $foodEligibleVehicleTypeIds, $taxiEnabled) {
        if ($taxiEnabled) {
            // A vehicle type is selectable either because it has ride pricing set up in
            // this service location's zones, or because it's on Food Delivery's own
            // eligibility list. Food's delivery fee is store-level (flat/per-store), not
            // zone/vehicle-type priced, so a food-only vehicle type should never require
            // a taxi price to appear.
            $query->whereHas('zoneType.zone', function ($q) use ($service_location) {
                $q->where('service_location_id', $service_location->id);
            });

            if (! empty($foodEligibleVehicleTypeIds)) {
                $query->orWhereIn('id', $foodEligibleVehicleTypeIds);
            }
        } else {
            // Taxi & Delivery is off: a taxi-priced ZoneType shouldn't make a vehicle type
            // selectable — a driver could sign up for it and never receive a single job.
            // Only the food-eligible list counts here.
            $query->whereIn('id', $foodEligibleVehicleTypeIds);
        }
    })
    ->where(function ($query) {
        $query->where('is_taxi', request()->transport_type)
              ->orWhere('is_taxi', 'both');
    })
    ->get();

        return $this->respondSuccess($response);
    }

    /**
     * Vehicle type ids on Food Delivery's driver-eligibility allowlist, when the module
     * is installed and enabled. Returns [] otherwise (no-op for the caller's OR clause).
     *
     * @return array<int, string>
     */
    private function foodDeliveryEligibleVehicleTypeIds(): array
    {
        if (! class_exists(\Modules\FoodDelivery\Models\FoodDeliveryVehicleType::class)) {
            return [];
        }

        if ((int) get_settings('food-delivery-addon') !== 1) {
            return [];
        }

        return \Modules\FoodDelivery\Models\FoodDeliveryVehicleType::query()
            ->pluck('vehicle_type_id')
            ->all();
    }

    public function getSubVehicleTypesByServiceLocation(ServiceLocation $service_location)
    {

        $vehicle_type = request()->input('vehicle_type');
        $sub_vehicle_type = SubVehicleType::where('vehicle_type_id',$vehicle_type )->pluck('sub_vehicle_type_id')->toArray();

        $response = $this->vehicle_type->whereActive(true)
        ->whereIn('id', $sub_vehicle_type)
        ->get();

        return $this->respondSuccess($response);
    }
}
