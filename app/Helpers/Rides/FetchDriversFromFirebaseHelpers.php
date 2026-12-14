<?php

namespace App\Helpers\Rides;

use Kreait\Firebase\Contract\Database;
use App\Support\Geo\Haversine;
use Sk\Geohash\Geohash;
use Carbon\Carbon;
use App\Models\Request\RequestMeta;
use Illuminate\Support\Facades\DB;
use App\Models\Request\Request;
use Illuminate\Support\Facades\Log;
use App\Base\Constants\Setting\Settings;
use App\Models\Admin\Driver;
use App\Jobs\Notifications\SendPushNotification;
use App\Models\Request\DriverRejectedRequest;
use App\Models\Master\Preference;
use App\Helpers\Rides\NoDriversFoundNotifyHelper;
use App\Jobs\NoDriverFoundNotifyJob;
use App\Models\Master\PreferencePrices;


trait FetchDriversFromFirebaseHelpers
{
    use NoDriversFoundHelper;


    /**
     * Respond with drivers data.
     * Status code = 200
     *
     * @param mixed|null $data
     * @param string|null $message
     * @return \Illuminate\Http\JsonResponse
     */
    //
    protected function fetchDriversFromFirebase($request_detail, $database)
    {
        Log::channel('activity')->info(['FetchDrivers' => 'FromFirebaseHelpers']);
        if ($request_detail->requestMeta()->exists()) {

            return null;
        }


        $pick_lat = $request_detail->pick_lat;
        $pick_lng = $request_detail->pick_lng;
        $drop_lat = $request_detail->drop_lat;
        $drop_lng = $request_detail->drop_lng;
        $user_detail = $request_detail->userDetail;
        $type_id = $request_detail->zoneType->type_id;
        $type_Capacity = $request_detail->zoneType->vehicleType->capacity;

        // Food: search drivers across every vehicle type the admin marked eligible for
        // food delivery in this zone, not just the single type_id the request happened
        // to be assigned (resolveZoneTypeForStore() picks only the first eligible match).
        $vehicle_type_ids = [$type_id];

        if ($request_detail->transport_type === 'food'
            && class_exists(\Modules\FoodDelivery\Services\FoodDriverEligibilityService::class)
        ) {
            $eligibleTypeIds = app(\Modules\FoodDelivery\Services\FoodDriverEligibilityService::class)->eligibleVehicleTypeIds();

            if ($eligibleTypeIds !== []) {
                $zoneVehicleTypeIds = \App\Models\Admin\ZoneType::query()
                    ->where('zone_id', $request_detail->zoneType->zone_id)
                    ->where('active', 1)
                    ->whereIn('transport_type', ['delivery', 'both'])
                    ->whereIn('type_id', $eligibleTypeIds)
                    ->pluck('type_id')
                    ->unique()
                    ->values()
                    ->all();

                if ($zoneVehicleTypeIds !== []) {
                    $vehicle_type_ids = $zoneVehicleTypeIds;
                }
            }
        }

        $driver_search_radius = get_settings('driver_search_radius') ?: 30;

        if ($request_detail->transport_type === 'food') {
            $foodRadius = get_settings('food_driver_search_radius_km');
            if ($foodRadius !== null && $foodRadius !== '') {
                $driver_search_radius = $foodRadius;
            }
        }

        if ($request_detail->transport_type === 'grocery') {
            $groceryRadius = get_settings('grocery_driver_search_radius_km');
            if ($groceryRadius !== null && $groceryRadius !== '') {
                $driver_search_radius = $groceryRadius;
            }
        }

        $radius = kilometer_to_miles($driver_search_radius);

        $calculatable_radius = ($radius / 2);

        $calulatable_lat = 0.0144927536231884 * $calculatable_radius;
        $calulatable_long = 0.0181818181818182 * $calculatable_radius;

        $lower_lat = ($pick_lat - $calulatable_lat);
        $lower_long = ($pick_lng - $calulatable_long);

        $higher_lat = ($pick_lat + $calulatable_lat);
        $higher_long = ($pick_lng + $calulatable_long);

        $g = new Geohash();

        $lower_hash = $g->encode($lower_lat, $lower_long, 12);
        $higher_hash = $g->encode($higher_lat, $higher_long, 12);

        $conditional_timestamp = Carbon::now()->subMinutes(7)->timestamp;

        $fire_drivers = $database->getReference('drivers')->orderByChild('g')->startAt($lower_hash)->endAt($higher_hash)->getValue();

        $firebase_drivers = [];

        $i = -1;

        foreach ($fire_drivers as $key => $fire_driver) {
            $i += 1;

            $driver_updated_at = Carbon::createFromTimestamp($fire_driver['updated_at'] / 1000)->timestamp;

            $flag = true;
            $preferenceIds = [];
            $ridePreferences = $request_detail->preferenceDetail()->pluck('preference_price_id');

            if (count($ridePreferences) > 0) {
                $preferenceIds = PreferencePrices::whereIn('id', $ridePreferences)->pluck('preference_id')->toArray();

            }

            if (count($ridePreferences) > 0) {

                $flag = false;

                if (array_key_exists('preferences', $fire_driver)) {

                    foreach ($preferenceIds as $key => $pref) {
                        $flag = in_array($pref, $fire_driver['preferences']);
                        if (!$flag) {
                            break;
                        }
                    }


                }
            }

            if ($request_detail->shared_ride) {
                if ($flag && array_key_exists('vehicle_types', $fire_driver) && array_intersect($vehicle_type_ids, $fire_driver['vehicle_types']) && $fire_driver['is_active'] == 1 && $conditional_timestamp < $driver_updated_at) {

                    $shared_route_flag = true;

                    $current_ride_route_coordinates = null;
                    //get line string from helper
                    $current_ride_route_coordinates = get_line_string($pick_lat, $pick_lng, $drop_lat, $drop_lng);

                    if ($current_ride_route_coordinates != null) {

                        $driver = Driver::where('id', $fire_driver['id'])->first();

                        $shared_rides = $driver->requestDetail()
                            ->where('is_cancelled', false)
                            ->where('is_completed', false)
                            ->where('shared_ride', true)
                            ->get();

                        if (count($shared_rides)) {

                            $shared_route_flag = false;
                        }

                        foreach ($shared_rides as $key => $shared_ride) {

                            $shared_ride_route_coordinates = null;

                            $shared_ride_route_coordinates = get_line_string($fire_driver['l'][0], $fire_driver['l'][1], $shared_ride->drop_lat, $shared_ride->drop_lng);

                            if ($shared_ride_route_coordinates != null) {

                                // $current_ride_points = collect($current_ride_route_coordinates->getPoints())->map(fn($p) => [$p->getLat(), $p->getLng()]);
                                // $shared_ride_points = collect($shared_ride_route_coordinates->getPoints())->map(fn($p) => [$p->getLat(), $p->getLng()]);
                                $current_ride_points = collect($current_ride_route_coordinates->toArray()['coordinates'])
                                    ->map(fn($p) => [$p[1], $p[0]]); // lat, lng

                                $shared_ride_points = collect($shared_ride_route_coordinates->toArray()['coordinates'])
                                    ->map(fn($p) => [$p[1], $p[0]]);

                                // tolerance in meters
                                $tolerance = 50;

                                foreach ($shared_ride_points as $sPoint) {
                                    foreach ($current_ride_points as $cPoint) {
                                        if (haversineDistance($sPoint, $cPoint) <= $tolerance) {
                                            $shared_route_flag = true;
                                            break 3;
                                        }
                                    }
                                }
                            }
                        }
                    }

                    $distance = distance_between_two_coordinates($pick_lat, $pick_lng, $fire_driver['l'][0], $fire_driver['l'][1], 'K');

                    $driver = Driver::where('id', $fire_driver['id'])->first();
                    $shared_capacity_flag = ($type_Capacity - $driver->occupied_seats) >= $request_detail->seats_taken;


                    if ($shared_route_flag && $shared_capacity_flag && $distance <= $driver_search_radius) {

                        $firebase_drivers[$fire_driver['id']]['distance'] = $distance;

                    }

                }
            }
            else {

                if ($flag && array_key_exists('vehicle_type', $fire_driver) && in_array($fire_driver['vehicle_type'], $vehicle_type_ids) && $fire_driver['is_active'] == 1 && $fire_driver['is_available'] == 1 && $conditional_timestamp < $driver_updated_at) {


                    $distance = distance_between_two_coordinates($pick_lat, $pick_lng, $fire_driver['l'][0], $fire_driver['l'][1], 'K');

                    if ($distance <= $driver_search_radius) {

                        $firebase_drivers[$fire_driver['id']]['distance'] = $distance;

                    }

                }
                elseif ($flag && array_key_exists('vehicle_types', $fire_driver) && array_intersect($vehicle_type_ids, $fire_driver['vehicle_types']) && $fire_driver['is_active'] == 1 && $fire_driver['is_available'] == 1 && $conditional_timestamp < $driver_updated_at) {


                    $distance = distance_between_two_coordinates($pick_lat, $pick_lng, $fire_driver['l'][0], $fire_driver['l'][1], 'K');

                    if ($distance <= $driver_search_radius) {

                        $firebase_drivers[$fire_driver['id']]['distance'] = $distance;

                    }

                }

            }

        }

        asort($firebase_drivers);

        $current_date = Carbon::now();

        if (!empty($firebase_drivers)) {

            $nearest_driver_ids = [];

            $removable_driver_ids = [];

            foreach ($firebase_drivers as $key => $firebase_driver) {

                $nearest_driver_ids[] = $key;



                if ($drop_lat == null) {
                    goto for_each_end;
                }

                $has_enabled_my_route_drivers = Driver::where('id', $key)->where('active', 1)->where('approve', 1)->where(function ($query) use ($request_detail) {
                    $query->where('transport_type', $request_detail->transport_type)->orWhere('transport_type', 'both');
                })->where('enable_my_route_booking', 1)->whereNotNull('my_route_address')->whereNotNull('my_route_lat')->first();

                $route_coordinates = null;

                if ($has_enabled_my_route_drivers) {

                    Log::info("my-route-driver");

                    //get line string from helper
                    $route_coordinates = get_line_string($pick_lat, $pick_lng, $drop_lat, $drop_lng);

                }
                if ($has_enabled_my_route_drivers != null& $route_coordinates != null) {

                    Log::info("coming-to-check");

                    $enabled_route_matched = $has_enabled_my_route_drivers->whereIntersects('route_coordinates', $route_coordinates)->first();
                    Log::info("route-match-or-not");

                    if (!$enabled_route_matched) {

                        $removable_driver_ids[] = $key;
                    }

                    $current_location_of_driver = $has_enabled_my_route_drivers->enabledRoutes()->whereDate('created_at', $current_date)->orderBy('created_at', 'desc')->first();

                    if ($current_location_of_driver) {

                        $distance_between_drop_to_my_route = distance_between_two_coordinates($drop_lat, $drop_lng, $has_enabled_my_route_drivers->my_route_lat, $has_enabled_my_route_drivers->my_route_lng, 'K');

                        if ($distance_between_drop_to_my_route > 5) {

                            $removable_driver_ids[] = $key;

                        }


                    }

                }

                for_each_end:
            }

            $rejected_driver_ids = DriverRejectedRequest::where('request_id', $request_detail->id)->pluck('driver_id')->toArray();

            $nearest_driver_ids = array_diff($nearest_driver_ids, $removable_driver_ids);

            // Food: exclude reject + order-level skips together. If that empties an otherwise
            // non-empty radius pool, clear skips/rejects and allow the same driver(s) again.
            if (
                $request_detail->transport_type === 'food'
                && $request_detail->food_order_id
                && class_exists(\Modules\FoodDelivery\Services\FoodDriverSkipService::class)
            ) {
                /** @var \Modules\FoodDelivery\Services\FoodDriverSkipService $skipService */
                $skipService = app(\Modules\FoodDelivery\Services\FoodDriverSkipService::class);
                $foodOrder = $skipService->orderForRequest($request_detail);
                $skippedIds = $foodOrder ? $skipService->skippedIds($foodOrder) : [];
                $foodExcludeIds = array_values(array_unique(array_map(
                    'intval',
                    array_merge($rejected_driver_ids, $skippedIds)
                )));
                $beforeFoodExclude = $nearest_driver_ids;
                if ($foodExcludeIds !== []) {
                    $nearest_driver_ids = array_values(array_diff($nearest_driver_ids, $foodExcludeIds));
                    if (
                        count($nearest_driver_ids) === 0
                        && count($beforeFoodExclude) > 0
                        && $foodOrder
                    ) {
                        $skipService->clearAndAllowDriversAgain(
                            $foodOrder,
                            $request_detail,
                            $foodExcludeIds
                        );
                        $nearest_driver_ids = array_values($beforeFoodExclude);
                        // Progress the trip search clock so rapid alone-reject loops
                        // still exhaust into no-driver / food redispatch caps.
                        $request_detail->attempt_for_schedule += 1;
                        $request_detail->save();
                    }
                }
            } else {
                $nearest_driver_ids = array_diff($nearest_driver_ids, $rejected_driver_ids);
            }

            if (count($nearest_driver_ids) == 0) {

                $request_detail->attempt_for_schedule += 1;
                $request_detail->save();

                $no_of_attempts = get_settings('maximum_time_for_find_drivers_for_regular_ride');

                $no_of_attempts += 3;

                if (!$request_detail->is_later && $request_detail->attempt_for_schedule > $no_of_attempts) {

                    // Update cancel param in firebase
                    $database->getReference('requests/' . $request_detail->id)->update(['is_cancel' => 1]);

                    $database->getReference('request-meta/' . $request_detail->id)->remove();
                    $database->getReference('requests/' . $request_detail->id)->remove();

                    $no_driver_request_ids = [];
                    $no_driver_request_ids[0] = $request_detail->id;
                    $this->noDriverFound($no_driver_request_ids, $database);
                }

                return null;


            }

            $driver_search_radius = get_settings('driver_search_radius') ?: 30;

        if ($request_detail->transport_type === 'food') {
            $foodRadius = get_settings('food_driver_search_radius_km');
            if ($foodRadius !== null && $foodRadius !== '') {
                $driver_search_radius = $foodRadius;
            }
        }

        if ($request_detail->transport_type === 'grocery') {
            $groceryRadius = get_settings('grocery_driver_search_radius_km');
            if ($groceryRadius !== null && $groceryRadius !== '') {
                $driver_search_radius = $groceryRadius;
            }
        }

            // Bound parameters only (see App\Support\Geo\Haversine).
            $haversine = Haversine::sql('pick_lat', 'pick_lng');
            $haversine_bindings = Haversine::bindings($pick_lat, $pick_lng);
            // Drivers already at the concurrent pending-offer cap (or any pending meta when multi-offer is off).
            $meta_drivers = $this->driversAtPendingOfferCap($haversine, $haversine_bindings, $driver_search_radius);


            $nearest_drivers = Driver::where('active', 1)
                ->where('approve', 1)
                ->when($request_detail->transport_type === 'food', function ($query) use ($request_detail) {
                    $query->where('accepts_food_delivery', true)
                        ->where(function ($inner) {
                            $inner->where('transport_type', 'delivery')
                                ->orWhere('transport_type', 'both')
                                ->orWhere('transport_type', 'food');
                        });

                    // Subscription mode: only subscribed drivers get food offers.
                    if (get_settings('driver_register_module') === 'subscription') {
                        $query->where('is_subscribed', true);
                    }

                    if (class_exists(\Modules\FoodDelivery\Services\FoodDriverEligibilityService::class)) {
                        $eligibleIds = app(\Modules\FoodDelivery\Services\FoodDriverEligibilityService::class)->eligibleVehicleTypeIds();
                        if ($eligibleIds !== []) {
                            $query->where(function ($vehicleQuery) use ($eligibleIds) {
                                $vehicleQuery->whereIn('vehicle_type', $eligibleIds)
                                    ->orWhereHas('driverVehicleTypeDetail', function ($dvt) use ($eligibleIds) {
                                        $dvt->whereIn('vehicle_type', $eligibleIds);
                                    });
                            });
                        }
                    }

                    // COD food: exclude drivers blocked by outstanding cash remittance.
                    $paymentOpt = (int) ($request_detail->payment_opt ?? 0);
                    if (
                        $paymentOpt === (int) \App\Base\Constants\Taxi\PaymentType::CASH
                        && class_exists(\App\Models\Driver\Cod\DriverCodBalance::class)
                        && class_exists(\Modules\FoodDelivery\Services\DriverCodLedgerService::class)
                    ) {
                        $ledger = app(\Modules\FoodDelivery\Services\DriverCodLedgerService::class);
                        if ($ledger->isEnabled() && $ledger->shouldBlockOnLimit()) {
                            $limit = $ledger->outstandingLimit();
                            $blockedIds = \App\Models\Driver\Cod\DriverCodBalance::query()
                                ->where(function ($cod) use ($limit) {
                                    $cod->whereNotNull('cod_blocked_at');
                                    if ($limit > 0) {
                                        $cod->orWhere('outstanding_amount', '>=', $limit);
                                    }
                                })
                                ->pluck('driver_id')
                                ->all();
                            if ($blockedIds !== []) {
                                $query->whereNotIn('id', $blockedIds);
                            }
                        }
                    }
                })
                ->when($request_detail->transport_type === 'grocery', function ($query) use ($request_detail) {
                    $query->where('accepts_grocery_delivery', true)
                        ->where(function ($inner) {
                            $inner->where('transport_type', 'delivery')
                                ->orWhere('transport_type', 'both')
                                ->orWhere('transport_type', 'food');
                        });

                    // Subscription mode: only subscribed drivers get grocery offers.
                    if (get_settings('driver_register_module') === 'subscription') {
                        $query->where('is_subscribed', true);
                    }

                    // COD grocery: exclude drivers blocked by outstanding cash remittance.
                    // Shares the same DriverCodBalance ledger food uses (one COD balance per driver, platform-wide).
                    $paymentOpt = (int) ($request_detail->payment_opt ?? 0);
                    if (
                        $paymentOpt === (int) \App\Base\Constants\Taxi\PaymentType::CASH
                        && class_exists(\App\Models\Driver\Cod\DriverCodBalance::class)
                        && class_exists(\Modules\Grocery\Services\GroceryCodLedgerService::class)
                    ) {
                        $ledger = app(\Modules\Grocery\Services\GroceryCodLedgerService::class);
                        if ($ledger->isEnabled() && $ledger->shouldBlockOnLimit()) {
                            $limit = $ledger->outstandingLimit();
                            $blockedIds = \App\Models\Driver\Cod\DriverCodBalance::query()
                                ->where(function ($cod) use ($limit) {
                                    $cod->whereNotNull('cod_blocked_at');
                                    if ($limit > 0) {
                                        $cod->orWhere('outstanding_amount', '>=', $limit);
                                    }
                                })
                                ->pluck('driver_id')
                                ->all();
                            if ($blockedIds !== []) {
                                $query->whereNotIn('id', $blockedIds);
                            }
                        }
                    }
                })
                ->whereIn('id', $nearest_driver_ids)
                ->whereNotIn('id', $meta_drivers)
                ->orderByRaw("FIELD(id, " . implode(',', $nearest_driver_ids) . ")")
                ->limit(10)
                ->get();



            if ($nearest_drivers->count() == 0) {

                $request_detail->attempt_for_schedule += 1;
                $request_detail->save();

                $no_of_attempts = get_settings('maximum_time_for_find_drivers_for_regular_ride');

                $no_of_attempts += 3;

                if (!$request_detail->is_later && $request_detail->attempt_for_schedule > $no_of_attempts) {

                    $database->getReference('requests/' . $request_detail->id)->update(['is_cancel' => 1]);
                    $database->getReference('request-meta/' . $request_detail->id)->remove();

                    $no_driver_request_ids = [];
                    $no_driver_request_ids[0] = $request_detail->id;
                    $this->noDriverFound($no_driver_request_ids, $database);
                }

                return null;
            }
            //Create Meta & Send Ride Request to the Nearest Drivers
            $selected_drivers = [];
            $i = 0;
            foreach ($nearest_drivers as $driver_key => $driver) {

                // $selected_drivers[$i]["request_id"] = $request_detail->id;
                foreach ($firebase_drivers as $key => $firebase_driver) {

                    if ($driver->id == $key) {
                        $selected_drivers[$i]["distance_to_pickup"] = $firebase_driver['distance'];
                    }
                }

                if (!$request_detail->if_dispatch) {
                    $selected_drivers[$i]["user_id"] = $user_detail->id;
                }
                $selected_drivers[$i]["driver_id"] = $driver->id;
                $selected_drivers[$i]["active"] = 1;
                $selected_drivers[$i]["assign_method"] = 1;
                $selected_drivers[$i]["created_at"] = date('Y-m-d H:i:s');
                $selected_drivers[$i]["updated_at"] = date('Y-m-d H:i:s');


                // Add Driver into Firebase Request Meta
                $database->getReference('request-meta/' . $request_detail->id)->set(['driver_id' => $driver->id, 'request_id' => $request_detail->id, 'user_id' => $request_detail->user_id, 'active' => 1, 'updated_at' => Database::SERVER_TIMESTAMP]);


                $driver = Driver::find($driver->id);

                $notifable_driver = $driver->user;


                // Log::info("notifable_driver Assigned Driver");

                // Log::info($notifable_driver);


                // $title = custom_trans('new_request_title',[],$notifable_driver->lang);
                // $body = custom_trans('new_request_body',[],$notifable_driver->lang);
                // $push_data = ['title' => $title,'message' => $body,'push_type'=>'meta-request'];

                // dispatch(new SendPushNotification($notifable_driver,$title,$body,$push_data));

                $notification = DB::table('notification_channels')
                    ->where('topics', 'User Ride Later') // Match the correct topic
                    ->first();

                //    send push notification 
                if ($notification && $notification->push_notification == 1) {
                    // Determine the user's language or default to 'en'
                    $userLang = $notifable_driver->lang ?? 'en';
                    // dd($userLang);

                    // Fetch the translation based on user language or fall back to 'en'
                    $translation = DB::table('notification_channels_translations')
                        ->where('notification_channel_id', $notification->id)
                        ->where('locale', $userLang)
                        ->first();

                    // If no translation exists, fetch the default language (English)
                    if (!$translation) {
                        $translation = DB::table('notification_channels_translations')
                            ->where('notification_channel_id', $notification->id)
                            ->where('locale', 'en')
                            ->first();
                    }

                    $title = $translation->push_title ?? $notification->push_title;
                    $body = strip_tags($translation->push_body ?? $notification->push_body);
                    $push_data = ['title' => $title, 'message' => $body, 'push_type' => 'meta-request'];
                    dispatch(new SendPushNotification($notifable_driver, $title, $body, $push_data));
                }


                if (get_settings('trip_dispatch_type') == 0) {
                    $selected_drivers[$i]["active"] = 1;
                }
                else {
                    if ($driver_key == 0) {
                        break;
                    }
                }

                $i++;
            }


            foreach ($selected_drivers as $key => $selected_driver) {
                $this->createRequestMetaIfUnderCap($request_detail, $selected_driver);
            }

            return "success";


        }
        else {

            $request_detail->attempt_for_schedule += 1;
            $request_detail->save();

            $no_of_attempts = get_settings('maximum_time_for_find_drivers_for_regular_ride');

            $no_of_attempts += 3;

            if (!$request_detail->is_later && $request_detail->attempt_for_schedule > $no_of_attempts) {

                $database->getReference('requests/' . $request_detail->id)->update(['is_cancel' => 1]);
                $database->getReference('request-meta/' . $request_detail->id)->remove();
                $database->getReference('requests/' . $request_detail->id)->remove();

                $no_driver_request_ids = [];
                $no_driver_request_ids[0] = $request_detail->id;
                $this->noDriverFound($no_driver_request_ids, $database);
            }
            return null;

        }



    }

    /**
     * Drivers who must not receive another pending offer (at/over cap).
     * When multi-offer is off, any driver with a nearby pending meta is excluded (legacy).
     */
    protected function driversAtPendingOfferCap(string $haversine, array $haversine_bindings, $driver_search_radius): array
    {
        $multiOfferEnabled = (string) get_settings('enable_multi_offer_inbox') === '1';
        $cap = max(1, min(10, (int) (get_settings('max_concurrent_pending_offers_per_driver') ?: 3)));

        if (! $multiOfferEnabled || $cap <= 1) {
            return RequestMeta::whereHas('request.requestPlace', function ($query) use ($haversine, $haversine_bindings, $driver_search_radius) {
                $query->select('request_places.*')->selectRaw("{$haversine} AS distance", $haversine_bindings)
                    ->whereRaw("{$haversine} < ?", array_merge($haversine_bindings, [$driver_search_radius]));
            })->pluck('driver_id')->toArray();
        }

        return RequestMeta::query()
            ->select('driver_id')
            ->whereNotNull('driver_id')
            ->where('active', true)
            ->groupBy('driver_id')
            ->havingRaw('COUNT(*) >= ?', [$cap])
            ->pluck('driver_id')
            ->toArray();
    }

    /**
     * Insert RequestMeta only if the driver is still under the pending-offer cap.
     */
    protected function createRequestMetaIfUnderCap($request_detail, array $selected_driver): bool
    {
        $driverId = $selected_driver['driver_id'] ?? null;
        if (! $driverId) {
            return false;
        }

        $multiOfferEnabled = (string) get_settings('enable_multi_offer_inbox') === '1';
        $cap = max(1, min(10, (int) (get_settings('max_concurrent_pending_offers_per_driver') ?: 3)));

        return (bool) DB::transaction(function () use ($request_detail, $selected_driver, $driverId, $multiOfferEnabled, $cap) {
            $pendingCount = RequestMeta::where('driver_id', $driverId)
                ->where('active', true)
                ->lockForUpdate()
                ->count();

            $allowed = $multiOfferEnabled ? $cap : 1;
            if ($pendingCount >= $allowed) {
                return false;
            }

            $request_detail->requestMeta()->create($selected_driver);

            return true;
        });
    }

}