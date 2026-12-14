<?php

namespace Modules\FoodDelivery\Services;

use App\Jobs\Notifications\SendPushNotification;
use App\Models\Admin\Driver;
use App\Models\Request\Request;
use App\Models\Request\RequestPlace;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;
use Kreait\Firebase\Database as FirebaseDatabase;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Models\FoodOrder;

/**
 * Creates and manages taxi Request trips for food delivery orders (dispatch, assign, redispatch).
 */
class FoodTripService
{
    /**
     * FoodTripService constructor.
     *
     * @param  FoodDriverEligibilityService  $eligibility
     * @param  FoodDriverMatchingService  $matching
     * @param  Database  $database
     */
    public function __construct(
        private readonly FoodDriverEligibilityService $eligibility,
        private readonly FoodDriverMatchingService $matching,
        private readonly Database $database,
    ) {
    }

    /**
     * Whether this order should create / search for a driver trip.
     */
    public function shouldDispatchForOrder(FoodOrder $order): bool
    {
        if ($order->order_type !== FoodOrderType::Delivery) {
            return false;
        }

        if ((int) get_settings('food_show_on_driver_app') !== 1) {
            return false;
        }

        if ($order->request_id) {
            return false;
        }

        return true;
    }

    /**
     * Dispatch a trip when the configured assign-when trigger matches (e.g. accept / ready).
     */
    public function maybeDispatch(FoodOrder $order, string $trigger): void
    {
        if (! $this->shouldDispatchForOrder($order)) {
            return;
        }

        $when = get_settings('food_driver_assign_when') ?: 'ready';

        if ($when !== $trigger) {
            return;
        }

        $this->createTripAndDispatch($order);
    }

    /**
     * Create a Request trip for the order and start driver matching when allowed.
     */
    public function createTripAndDispatch(FoodOrder $order): ?Request
    {
        if (! $this->shouldDispatchForOrder($order)) {
            return $order->request_id ? Request::query()->find($order->request_id) : null;
        }

        return $this->createTripForOrder($order, dispatchMatching: true);
    }

    /**
     * Manually assign an eligible driver to the order’s trip (admin / support).
     */
    public function assignDriver(FoodOrder $order, string $driverId): FoodOrder
    {
        $order->loadMissing(['store', 'user']);

        $driver = Driver::query()
            ->where('id', $driverId)
            ->where('active', 1)
            ->where('approve', 1)
            ->firstOrFail();

        if (! $this->eligibility->isDriverEligibleForManualAssignment($driver)) {
            abort(422, 'Selected driver is not eligible for food delivery (must be delivery/both, opted in, and allowed vehicle type).');
        }

        app(DriverCodEligibilityService::class)->assertCanAcceptOrder($order, $driver);

        $request = $this->resolveOrCreateTripForOrder($order, dispatchMatching: false);

        $isLater = (bool) $request->is_later;
        $isDriverStarted = ! $isLater;

        $request->update([
            'driver_id' => $driver->id,
            'accepted_at' => now(),
            'is_driver_started' => $isDriverStarted,
            'assign_method' => 0,
        ]);

        $this->database->getReference('requests/'.$request->id)->update([
            'driver_id' => $driver->id,
            'is_accept' => 1,
            'updated_at' => FirebaseDatabase::SERVER_TIMESTAMP,
        ]);

        // Pulse request-meta so online drivers refresh, then remove (same as accept flow).
        $this->database->getReference('request-meta/'.$request->id)->set([
            'driver_id' => $driver->id,
            'request_id' => $request->id,
            'user_id' => $request->user_id,
            'active' => 1,
            'is_accepted' => 1,
            'updated_at' => FirebaseDatabase::SERVER_TIMESTAMP,
        ]);
        $this->database->getReference('request-meta/'.$request->id)->remove();

        $request->requestMeta()->update(['active' => 0]);

        $driver->update(['available' => ! $isDriverStarted]);

        $this->database->getReference('drivers/driver_'.$driver->id)->update([
            'is_available' => ! $isDriverStarted,
            'updated_at' => FirebaseDatabase::SERVER_TIMESTAMP,
        ]);

        $this->notifyDriverOfAssignment($driver, $request);

        $order->update(['status' => FoodOrderStatus::DriverAssigned]);

        return $order->fresh(['store', 'user']);
    }

    /**
     * Clear the assigned driver from the trip and roll status back when still driver_assigned.
     */
    public function unassignDriver(FoodOrder $order): FoodOrder
    {
        if (! $order->request_id) {
            return $order;
        }

        $request = Request::query()->find($order->request_id);
        if ($request && ! $request->is_completed && ! $request->is_cancelled) {
            $request->update([
                'driver_id' => null,
                'accepted_at' => null,
                'is_driver_started' => false,
                'is_driver_arrived' => false,
                'is_trip_start' => false,
            ]);

            $this->database->getReference('requests/'.$request->id)->update([
                'driver_id' => null,
                'is_accept' => 0,
                'updated_at' => FirebaseDatabase::SERVER_TIMESTAMP,
            ]);

            $this->database->getReference('request-meta/'.$request->id)->remove();
        }

        if ($order->status === FoodOrderStatus::DriverAssigned) {
            $order->update(['status' => FoodOrderStatus::ReadyForPickup]);
        }

        return $order->fresh();
    }

    /**
     * Driver releases the trip pre-pickup; order stays live and a new trip is dispatched.
     */
    public function redispatchAfterDriverRelease(
        FoodOrder $order,
        ?string $reasonCode = null,
        ?string $reasonText = null
    ): FoodOrder {
        $order->loadMissing('trip');

        if ($order->status?->isTerminal()) {
            abort(422, 'Redispatch is not available for completed or cancelled orders.');
        }

        if ($order->status === FoodOrderStatus::PickedUp) {
            abort(422, 'Cannot redispatch after food has been picked up. Use failed delivery instead.');
        }

        if (! in_array($order->status, [
            FoodOrderStatus::ReadyForPickup,
            FoodOrderStatus::DriverAssigned,
        ], true)) {
            abort(422, 'Redispatch is only available when a driver is assigned and food is not picked up.');
        }

        $trip = $order->trip ?? ($order->request_id ? Request::query()->find($order->request_id) : null);

        if ($trip && (bool) $trip->is_trip_start) {
            abort(422, 'Cannot redispatch after the trip has started.');
        }

        return DB::transaction(function () use ($order, $trip, $reasonCode, $reasonText) {
            if ($trip && ! $trip->is_cancelled) {
                $driverId = $trip->driver_id;

                // Mark for observer no-op on food cancel engine.
                $trip->update([
                    'is_cancelled' => true,
                    'cancel_method' => '2',
                    'cancelled_at' => now(),
                    'custom_reason' => 'food_redispatch:'.($reasonCode ?: 'drv_other')
                        .($reasonText ? ' '.$reasonText : ''),
                    'driver_id' => null,
                ]);

                try {
                    $this->database->getReference('requests/'.$trip->id)->update([
                        'is_cancelled' => true,
                        'cancelled_by_driver' => true,
                        'driver_id' => null,
                    ]);
                    $this->database->getReference('requests/'.$trip->id)->remove();
                    $this->database->getReference('request-meta/'.$trip->id)->remove();
                    $this->database->getReference('bid-meta/'.$trip->id)->remove();
                } catch (\Throwable $e) {
                    Log::warning('Food redispatch: firebase clear failed', [
                        'order_id' => $order->id,
                        'request_id' => $trip->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                if ($driverId) {
                    Driver::query()->where('id', $driverId)->update(['available' => true]);
                    try {
                        $this->database->getReference('drivers/driver_'.$driverId)->update([
                            'is_available' => true,
                            'updated_at' => FirebaseDatabase::SERVER_TIMESTAMP,
                        ]);
                    } catch (\Throwable $e) {
                        // ignore firebase driver update errors
                    }
                }
            }

            $order->update([
                'request_id' => null,
                'status' => FoodOrderStatus::ReadyForPickup,
                'driver_search_attempts' => 0,
                'driver_search_exhausted_at' => null,
                'skipped_driver_ids' => [],
            ]);

            $order = $order->fresh(['store', 'user']);
            $this->createTripAndDispatch($order);

            return $order->fresh(['store', 'user', 'items.menuItem']);
        });
    }

    /**
     * Matching timed out with no driver. Keep the food order live and start a fresh trip search,
     * up to food_driver_search_max_attempts; then hold Ready and escalate (no more auto-trips).
     */
    public function redispatchAfterNoDriverFound(
        FoodOrder $order,
        ?string $reasonCode = null,
        ?string $reasonText = null
    ): FoodOrder {
        $order->loadMissing('trip');

        if ($order->status?->isTerminal()) {
            return $order->fresh(['store', 'user', 'items.menuItem']) ?? $order;
        }

        if ($order->status === FoodOrderStatus::PickedUp) {
            abort(422, 'Cannot redispatch after food has been picked up.');
        }

        $trip = $order->trip ?? ($order->request_id ? Request::query()->find($order->request_id) : null);

        if ($trip && (bool) $trip->is_trip_start) {
            abort(422, 'Cannot redispatch after the trip has started.');
        }

        $maxAttempts = max((int) (get_settings('food_driver_search_max_attempts') ?: 3), 1);
        $outcome = 'hold';

        $order = DB::transaction(function () use ($order, $trip, $reasonCode, $reasonText, $maxAttempts, &$outcome) {
            if ($trip) {
                $driverId = $trip->driver_id;

                if (! $trip->is_cancelled) {
                    $trip->update([
                        'is_cancelled' => true,
                        'cancel_method' => 0,
                        'cancelled_at' => now(),
                        'custom_reason' => 'food_redispatch:'.($reasonCode ?: 'sys_no_driver')
                            .($reasonText ? ' '.$reasonText : ''),
                        'driver_id' => null,
                    ]);
                } else {
                    $trip->update([
                        'custom_reason' => 'food_redispatch:'.($reasonCode ?: 'sys_no_driver')
                            .($reasonText ? ' '.$reasonText : ''),
                        'driver_id' => null,
                    ]);
                }

                try {
                    $this->database->getReference('requests/'.$trip->id)->remove();
                    $this->database->getReference('request-meta/'.$trip->id)->remove();
                    $this->database->getReference('bid-meta/'.$trip->id)->remove();
                } catch (\Throwable $e) {
                    Log::warning('Food no-driver redispatch: firebase clear failed', [
                        'order_id' => $order->id,
                        'request_id' => $trip->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                if ($driverId) {
                    Driver::query()->where('id', $driverId)->update(['available' => true]);
                    try {
                        $this->database->getReference('drivers/driver_'.$driverId)->update([
                            'is_available' => true,
                            'updated_at' => FirebaseDatabase::SERVER_TIMESTAMP,
                        ]);
                    } catch (\Throwable $e) {
                        // ignore
                    }
                }
            }

            $nextStatus = in_array($order->status, [
                FoodOrderStatus::ReadyForPickup,
                FoodOrderStatus::DriverAssigned,
            ], true)
                ? FoodOrderStatus::ReadyForPickup
                : $order->status;

            $alreadyExhausted = $order->driver_search_exhausted_at !== null
                || (int) $order->driver_search_attempts >= $maxAttempts;

            if ($alreadyExhausted) {
                $outcome = 'already_exhausted';
                $order->update([
                    'request_id' => null,
                    'status' => $nextStatus,
                    'driver_search_exhausted_at' => $order->driver_search_exhausted_at ?? now(),
                ]);

                return $order->fresh(['store', 'user', 'items.menuItem']) ?? $order;
            }

            $attempts = (int) $order->driver_search_attempts + 1;

            if ($attempts >= $maxAttempts) {
                $outcome = 'exhausted';
                $order->update([
                    'request_id' => null,
                    'status' => $nextStatus,
                    'driver_search_attempts' => $attempts,
                    'driver_search_exhausted_at' => now(),
                ]);

                return $order->fresh(['store', 'user', 'items.menuItem']) ?? $order;
            }

            $outcome = 'redispatch';
            $order->update([
                'request_id' => null,
                'status' => $nextStatus,
                'driver_search_attempts' => $attempts,
            ]);

            $order = $order->fresh(['store', 'user']);
            $this->createTripAndDispatch($order);

            return $order->fresh(['store', 'user', 'items.menuItem']);
        });

        if ($outcome === 'redispatch') {
            app(FoodCustomerNotificationService::class)->notifyFindingDriver($order);
        } elseif ($outcome === 'exhausted') {
            app(FoodCustomerNotificationService::class)->notifyDriverSearchExhausted($order);
            app(FoodStoreNotificationService::class)->notifyNoDriverAvailable($order);
            Log::warning('Food driver search exhausted; holding order until auto-cancel', [
                'order_id' => $order->id,
                'store_id' => $order->food_store_id,
                'order_no' => $order->order_no,
                'driver_search_attempts' => $order->driver_search_attempts,
                'max_attempts' => $maxAttempts,
                'driver_search_exhausted_at' => $order->driver_search_exhausted_at?->toIso8601String(),
            ]);
        }

        return $order;
    }

    private function resolveOrCreateTripForOrder(FoodOrder $order, bool $dispatchMatching): Request
    {
        if ($order->request_id) {
            $existing = Request::query()->find($order->request_id);
            if ($existing) {
                return $existing;
            }

            $order->update(['request_id' => null]);
            $order->refresh();
        }

        $trip = $this->createTripForOrder($order, $dispatchMatching);

        if (! $trip) {
            abort(422, 'Could not create a delivery trip for this order.');
        }

        return $trip;
    }

    private function createTripForOrder(FoodOrder $order, bool $dispatchMatching): ?Request
    {
        if ($order->order_type !== FoodOrderType::Delivery) {
            abort(422, 'Only delivery orders can create a driver trip.');
        }

        if ($order->request_id) {
            return Request::query()->find($order->request_id);
        }

        $order->loadMissing(['store', 'user']);

        $store = $order->store;
        if (! $store) {
            abort(422, 'Store not found for this order.');
        }

        $zoneId = $this->resolveStoreZoneId($store);
        if (! $zoneId) {
            abort(422, 'Restaurant zone is not set. Edit the store in Food Delivery → Stores and assign a zone (or set store coordinates inside a zone).');
        }

        $zoneType = $this->eligibility->resolveZoneTypeForStore((int) $zoneId);
        if (! $zoneType) {
            abort(422, 'No active delivery zone pricing found for this restaurant. Add a zone type with transport "delivery" or "both" in admin → zones.');
        }

        $pickLat = (float) $store->latitude;
        $pickLng = (float) $store->longitude;
        $dropLat = (float) $order->delivery_lat;
        $dropLng = (float) $order->delivery_lng;

        if (! $pickLat || ! $pickLng) {
            abort(422, 'Restaurant location (latitude/longitude) is missing. Update the store address/coordinates.');
        }

        if (! $dropLat || ! $dropLng) {
            abort(422, 'Customer delivery location is missing on this order.');
        }

        $serviceLocation = $zoneType->zone->serviceLocation;
        if (! $serviceLocation) {
            abort(422, 'Service location is not configured for this restaurant zone.');
        }

        $distance = distance_between_two_coordinates($pickLat, $pickLng, $dropLat, $dropLng, 'K');
        $distance = round(max($distance, 0.1), 2);

        $requestNumber = 'REQ_'.Carbon::now()->timestamp.rand(10, 99);

        $feeSplit = app(StoreEarningsService::class)
            ->computeDeliveryFeeSplit((float) $order->delivery_fee);
        $driverAmount = $feeSplit['driver'];
        $platformAmount = $feeSplit['platform'];

        if ((float) $order->delivery_fee_driver_amount <= 0) {
            $order->update([
                'delivery_fee_driver_amount' => $driverAmount,
                'delivery_fee_platform_amount' => $platformAmount,
            ]);
            $order->refresh();
        }

        $request = DB::transaction(function () use ($order, $zoneType, $serviceLocation, $requestNumber, $pickLat, $pickLng, $dropLat, $dropLng, $distance, $store) {
            $request = Request::query()->create([
                'request_number' => $requestNumber,
                'user_id' => $order->user_id,
                'zone_type_id' => $zoneType->id,
                'payment_opt' => $order->payment_opt ?? 1,
                'is_paid' => (bool) $order->is_paid,
                'unit' => (string) $zoneType->zone->unit,
                'requested_currency_code' => $serviceLocation->currency_code,
                'requested_currency_symbol' => $serviceLocation->currency_symbol,
                'service_location_id' => $serviceLocation->id,
                'transport_type' => 'food',
                'food_order_id' => $order->id,
                'request_eta_amount' => (float) $order->delivery_fee_driver_amount,
                'total_distance' => $distance,
                'total_time' => max((int) ceil($distance * 3), 5),
                'is_parcel' => false,
                // Automatic so cron / dispatch monitor can keep searching like taxi.
                'assign_method' => 0,
                'on_search' => true,
                'is_bid_ride' => false,
                'company_key' => $order->user?->company_key,
            ]);

            RequestPlace::query()->create([
                'request_id' => $request->id,
                'pick_lat' => $pickLat,
                'pick_lng' => $pickLng,
                'drop_lat' => $dropLat,
                'drop_lng' => $dropLng,
                'pick_address' => trim($store->name.' — '.$store->address),
                'drop_address' => $order->delivery_address,
                'pickup_poc_name' => $store->name,
                'pickup_poc_mobile' => $store->phone,
                'drop_poc_name' => $order->customer_name ?: $order->user?->name,
                'drop_poc_mobile' => $order->customer_mobile ?: $order->user?->mobile,
            ]);

            $order->update(['request_id' => $request->id]);

            return $request;
        });

        $this->database->getReference('requests/'.$request->id)->update([
            'request_id' => $request->id,
            'request_number' => $request->request_number,
            'service_location_id' => $request->service_location_id,
            'user_id' => $request->user_id,
            'trnasport_type' => 'food',
            'pick_address' => $store->name.' — '.$store->address,
            'drop_address' => $order->delivery_address,
            'assign_method' => 0,
            'active' => 1,
            'is_accept' => 0,
            'date' => $request->converted_created_at,
            'updated_at' => FirebaseDatabase::SERVER_TIMESTAMP,
        ]);

        if ($dispatchMatching) {
            $this->matching->dispatch($request->fresh(['zoneType.zone', 'requestPlace', 'userDetail']));
        }

        return $request;
    }

    /**
     * @param  \Modules\FoodDelivery\Models\FoodStore  $store
     */
    private function resolveStoreZoneId($store): ?string
    {
        if ($store->zone_id) {
            return (string) $store->zone_id;
        }

        if (! $store->latitude || ! $store->longitude) {
            return null;
        }

        $zone = find_zone((float) $store->latitude, (float) $store->longitude);
        if (! $zone) {
            Log::warning('Food trip: could not resolve zone from store coordinates', [
                'store_id' => $store->id,
                'lat' => $store->latitude,
                'lng' => $store->longitude,
            ]);

            return null;
        }

        $store->update(['zone_id' => $zone->id]);

        return (string) $zone->id;
    }

    private function notifyDriverOfAssignment(Driver $driver, Request $request): void
    {
        $notifiable = $driver->user;
        if (! $notifiable) {
            return;
        }

        $title = 'New food delivery assigned';
        $body = 'You have been assigned a food delivery order. Open the app to view trip details.';

        $notification = DB::table('notification_channels')
            ->where('topics', 'Food Driver Assignment')
            ->first();

        if ($notification && (int) $notification->push_notification === 1) {
            $userLang = $notifiable->lang ?? 'en';

            $translation = DB::table('notification_channels_translations')
                ->where('notification_channel_id', $notification->id)
                ->where('locale', $userLang)
                ->first();

            if (! $translation) {
                $translation = DB::table('notification_channels_translations')
                    ->where('notification_channel_id', $notification->id)
                    ->where('locale', 'en')
                    ->first();
            }

            $title = $translation->push_title ?? $notification->push_title ?? $title;
            $body = strip_tags($translation->push_body ?? $notification->push_body ?? $body);
            $body = str_replace('{name}', (string) ($notifiable->name ?? ''), $body);
        } elseif ($notification && (int) $notification->push_notification !== 1) {
            return;
        }

        dispatch(new SendPushNotification($notifiable, $title, $body, [
            'title' => $title,
            'message' => $body,
            'push_type' => 'meta-request',
        ]));
    }
}
