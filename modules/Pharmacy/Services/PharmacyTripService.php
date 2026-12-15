<?php

namespace Modules\Pharmacy\Services;

use App\Models\Admin\Driver;
use App\Models\Request\Request;
use App\Models\Request\RequestPlace;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;
use Kreait\Firebase\Database as FirebaseDatabase;
use Modules\FoodDelivery\Services\DriverCodEligibilityService;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Enums\PharmacyOrderType;
use Modules\Pharmacy\Enums\PharmacyPaymentMethod;
use Modules\Pharmacy\Models\PharmacyOrder;

/**
 * Creates and manages taxi Request trips for pharmacy delivery orders (dispatch, assign, redispatch).
 * Mirrors FoodDelivery's FoodTripService, retargeted at pharmacy_order_id / transport_type=pharmacy.
 */
class PharmacyTripService
{
    public function __construct(
        private readonly PharmacyDriverEligibilityService $eligibility,
        private readonly PharmacyDriverMatchingService $matching,
        private readonly Database $database,
    ) {
    }

    public function shouldDispatchForOrder(PharmacyOrder $order): bool
    {
        if ($order->type !== PharmacyOrderType::Delivery) {
            return false;
        }

        if ((int) get_settings('pharmacy_show_on_driver_app') !== 1) {
            return false;
        }

        return ! $order->request_id;
    }

    public function maybeDispatch(PharmacyOrder $order, string $trigger): void
    {
        if (! $this->shouldDispatchForOrder($order)) {
            return;
        }

        $when = get_settings('pharmacy_driver_assign_when') ?: 'ready';

        if ($when !== $trigger) {
            return;
        }

        $this->createTripAndDispatch($order);
    }

    public function createTripAndDispatch(PharmacyOrder $order): ?Request
    {
        if (! $this->shouldDispatchForOrder($order)) {
            return $order->request_id ? Request::query()->find($order->request_id) : null;
        }

        return $this->createTripForOrder($order, dispatchMatching: true);
    }

    public function assignDriver(PharmacyOrder $order, string $driverId): PharmacyOrder
    {
        $order->loadMissing(['store', 'user']);

        $driver = Driver::query()->where('id', $driverId)->where('active', 1)->where('approve', 1)->firstOrFail();

        if (! $this->eligibility->isDriverEligibleForManualAssignment($driver)) {
            abort(422, 'Selected driver is not eligible for pharmacy delivery.');
        }

        if ($order->payment_method === PharmacyPaymentMethod::Cash) {
            app(DriverCodEligibilityService::class)->assertCanAcceptCod($driver);
        }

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

        $order->update(['status' => PharmacyOrderStatus::DriverAssigned]);

        return $order->fresh(['store', 'user']);
    }

    public function unassignDriver(PharmacyOrder $order): PharmacyOrder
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

        if ($order->status === PharmacyOrderStatus::DriverAssigned) {
            $order->update(['status' => PharmacyOrderStatus::ReadyForPickup]);
        }

        return $order->fresh();
    }

    public function redispatchAfterDriverRelease(
        PharmacyOrder $order,
        ?string $reasonCode = null,
        ?string $reasonText = null
    ): PharmacyOrder {
        $order->loadMissing('trip');

        if ($order->status?->isTerminal()) {
            abort(422, 'Redispatch is not available for completed or cancelled orders.');
        }

        if ($order->status === PharmacyOrderStatus::PickedUp) {
            abort(422, 'Cannot redispatch after the order has been picked up. Use failed delivery instead.');
        }

        if (! in_array($order->status, [PharmacyOrderStatus::ReadyForPickup, PharmacyOrderStatus::DriverAssigned], true)) {
            abort(422, 'Redispatch is only available when a driver is assigned and not yet picked up.');
        }

        $trip = $order->trip ?? ($order->request_id ? Request::query()->find($order->request_id) : null);

        if ($trip && (bool) $trip->is_trip_start) {
            abort(422, 'Cannot redispatch after the trip has started.');
        }

        return DB::transaction(function () use ($order, $trip, $reasonCode, $reasonText) {
            if ($trip && ! $trip->is_cancelled) {
                $driverId = $trip->driver_id;

                $trip->update([
                    'is_cancelled' => true,
                    'cancel_method' => '2',
                    'cancelled_at' => now(),
                    'custom_reason' => 'pharmacy_redispatch:'.($reasonCode ?: 'drv_other').($reasonText ? ' '.$reasonText : ''),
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
                    Log::warning('Pharmacy redispatch: firebase clear failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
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

            $order->update([
                'request_id' => null,
                'status' => PharmacyOrderStatus::ReadyForPickup,
                'driver_search_attempts' => 0,
                'driver_search_exhausted_at' => null,
                'skipped_driver_ids' => [],
            ]);

            $order = $order->fresh(['store', 'user']);
            $this->createTripAndDispatch($order);

            return $order->fresh(['store', 'user', 'items.product']);
        });
    }

    public function redispatchAfterNoDriverFound(
        PharmacyOrder $order,
        ?string $reasonCode = null,
        ?string $reasonText = null
    ): PharmacyOrder {
        $order->loadMissing('trip');

        if ($order->status?->isTerminal()) {
            return $order->fresh(['store', 'user', 'items.product']) ?? $order;
        }

        if ($order->status === PharmacyOrderStatus::PickedUp) {
            abort(422, 'Cannot redispatch after the order has been picked up.');
        }

        $trip = $order->trip ?? ($order->request_id ? Request::query()->find($order->request_id) : null);

        if ($trip && (bool) $trip->is_trip_start) {
            abort(422, 'Cannot redispatch after the trip has started.');
        }

        $maxAttempts = max((int) (get_settings('pharmacy_driver_search_max_attempts') ?: 3), 1);
        $outcome = 'hold';

        $order = DB::transaction(function () use ($order, $trip, $reasonCode, $reasonText, $maxAttempts, &$outcome) {
            if ($trip) {
                $driverId = $trip->driver_id;

                if (! $trip->is_cancelled) {
                    $trip->update([
                        'is_cancelled' => true,
                        'cancel_method' => 0,
                        'cancelled_at' => now(),
                        'custom_reason' => 'pharmacy_redispatch:'.($reasonCode ?: 'sys_no_driver').($reasonText ? ' '.$reasonText : ''),
                        'driver_id' => null,
                    ]);
                } else {
                    $trip->update([
                        'custom_reason' => 'pharmacy_redispatch:'.($reasonCode ?: 'sys_no_driver').($reasonText ? ' '.$reasonText : ''),
                        'driver_id' => null,
                    ]);
                }

                try {
                    $this->database->getReference('requests/'.$trip->id)->remove();
                    $this->database->getReference('request-meta/'.$trip->id)->remove();
                    $this->database->getReference('bid-meta/'.$trip->id)->remove();
                } catch (\Throwable $e) {
                    Log::warning('Pharmacy no-driver redispatch: firebase clear failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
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

            $nextStatus = in_array($order->status, [PharmacyOrderStatus::ReadyForPickup, PharmacyOrderStatus::DriverAssigned], true)
                ? PharmacyOrderStatus::ReadyForPickup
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

                return $order->fresh(['store', 'user', 'items.product']) ?? $order;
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

                return $order->fresh(['store', 'user', 'items.product']) ?? $order;
            }

            $outcome = 'redispatch';
            $order->update([
                'request_id' => null,
                'status' => $nextStatus,
                'driver_search_attempts' => $attempts,
            ]);

            $order = $order->fresh(['store', 'user']);
            $this->createTripAndDispatch($order);

            return $order->fresh(['store', 'user', 'items.product']);
        });

        if ($outcome === 'exhausted') {
            Log::warning('Pharmacy driver search exhausted; holding order until auto-cancel', [
                'order_id' => $order->id,
                'store_id' => $order->pharmacy_store_id,
                'order_no' => $order->order_no,
            ]);
        }

        return $order;
    }

    private function resolveOrCreateTripForOrder(PharmacyOrder $order, bool $dispatchMatching): Request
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

    private function createTripForOrder(PharmacyOrder $order, bool $dispatchMatching): ?Request
    {
        if ($order->type !== PharmacyOrderType::Delivery) {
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
            abort(422, 'Pharmacy store zone is not set. Edit the store and assign a zone (or set store coordinates inside a zone).');
        }

        $zoneType = $this->eligibility->resolveZoneTypeForStore((int) $zoneId);
        if (! $zoneType) {
            abort(422, 'No active delivery zone pricing found for this store. Add a zone type with transport "delivery" or "both" in admin → zones.');
        }

        $pickLat = (float) $store->latitude;
        $pickLng = (float) $store->longitude;
        $dropLat = (float) $order->delivery_lat;
        $dropLng = (float) $order->delivery_lng;

        if (! $pickLat || ! $pickLng) {
            abort(422, 'Store location (latitude/longitude) is missing. Update the store address/coordinates.');
        }

        if (! $dropLat || ! $dropLng) {
            abort(422, 'Customer delivery location is missing on this order.');
        }

        $serviceLocation = $zoneType->zone->serviceLocation;
        if (! $serviceLocation) {
            abort(422, 'Service location is not configured for this store zone.');
        }

        $distance = distance_between_two_coordinates($pickLat, $pickLng, $dropLat, $dropLng, 'K');
        $distance = round(max($distance, 0.1), 2);

        $requestNumber = 'REQ_'.Carbon::now()->timestamp.rand(10, 99);

        $feeSplit = app(StoreEarningsService::class)->computeDeliveryFeeSplit((float) $order->delivery_fee);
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
                'payment_opt' => $order->payment_method?->paymentOpt() ?? 1,
                'unit' => (string) $zoneType->zone->unit,
                'requested_currency_code' => $serviceLocation->currency_code,
                'requested_currency_symbol' => $serviceLocation->currency_symbol,
                'service_location_id' => $serviceLocation->id,
                'transport_type' => 'pharmacy',
                'pharmacy_order_id' => $order->id,
                'request_eta_amount' => (float) $order->delivery_fee_driver_amount,
                'total_distance' => $distance,
                'total_time' => max((int) ceil($distance * 3), 5),
                'is_parcel' => false,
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
            'trnasport_type' => 'pharmacy',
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
            Log::warning('Pharmacy trip: could not resolve zone from store coordinates', [
                'store_id' => $store->id,
                'lat' => $store->latitude,
                'lng' => $store->longitude,
            ]);

            return null;
        }

        $store->update(['zone_id' => $zone->id]);

        return (string) $zone->id;
    }
}
