<?php

namespace Modules\WhatsApp\Services;

use App\Base\Constants\Masters\PaymentType;
use App\Helpers\Rides\FetchDriversFromFirebaseHelpers;
use App\Helpers\Rides\StoreEtaDetailForRideHelper;
use App\Models\Admin\GoodsType;
use App\Models\Admin\ZoneType;
use App\Models\Master\MobileAppSetting;
use App\Models\Master\PackageType;
use App\Models\Request\Request as RideRequest;
use App\Models\Request\RequestMeta;
use App\Models\User;
use App\Services\Maps\MapProviderFactory;
use App\Services\Rides\RideEventLogger;
use App\Transformers\User\EtaTransformer;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;
use Kreait\Firebase\Database as FirebaseDatabase;
use Throwable;

/**
 * Delivery booking bridge for WhatsApp — mirrors WhatsAppTaxiBookingService but uses
 * transport_type=delivery and requires goods_type_id/goods_type_quantity.
 */
class WhatsAppDeliveryBookingService
{
    use FetchDriversFromFirebaseHelpers;
    use StoreEtaDetailForRideHelper;
    use WhatsAppRideBookingHelpers;

    public function __construct(
        protected Database $database,
        protected WhatsAppSessionService $sessions,
    ) {}

    /**
     * Delivery service types currently active for the customer app's home screen,
     * restricted to the ones this WhatsApp flow knows how to book.
     *
     * @return list<string>
     */
    public function activeDeliveryServiceTypes(): array
    {
        $supported = ['normal', 'rental'];

        $active = MobileAppSetting::query()
            ->where('transport_type', 'delivery')
            ->where('active', 1)
            ->orderBy('order_by')
            ->pluck('service_type')
            ->unique()
            ->values()
            ->all();

        $ordered = array_values(array_intersect($supported, $active));

        return $ordered !== [] ? $ordered : ['normal'];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public function listGoodsTypes(): array
    {
        return GoodsType::query()
            ->active()
            ->orderBy('goods_type_name')
            ->get()
            ->map(fn (GoodsType $type) => [
                'id' => (string) $type->id,
                'name' => (string) $type->goods_type_name,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{zone_type_id: string, name: string, total: float, currency: string, distance: mixed, time: mixed}>
     */
    public function listVehicleOptions(float $pickLat, float $pickLng, float $dropLat, float $dropLng): array
    {
        $zone = find_zone($pickLat, $pickLng);
        if (! $zone) {
            throw new \RuntimeException('Service is not available at this pickup location.');
        }

        $route = MapProviderFactory::active()->directions($pickLat, $pickLng, $dropLat, $dropLng);
        $distanceMeters = $route?->distanceMeters;

        request()->merge(array_filter([
            'pick_lat' => $pickLat,
            'pick_lng' => $pickLng,
            'drop_lat' => $dropLat,
            'drop_lng' => $dropLng,
            'transport_type' => 'delivery',
            'ride_type' => 1,
            'distance' => $distanceMeters,
            'duration' => $route?->durationMinutes(),
        ], fn ($value) => $value !== null));

        $types = $zone->zoneType()
            ->whereHas('vehicleType', fn ($q) => $q->active())
            ->where(function ($q) {
                $q->where('transport_type', 'delivery')->orWhere('transport_type', 'both');
            })
            ->active()
            ->whereNull('drop_zone')
            ->get();

        if ($types->isEmpty()) {
            throw new \RuntimeException('No delivery vehicle types available in this zone.');
        }

        $etaJson = json_decode(fractal($types, new EtaTransformer)->toJson());
        $items = data_get($etaJson, 'data', []);
        if (! is_array($items)) {
            $items = [$items];
        }

        $options = [];
        foreach ($items as $item) {
            $options[] = [
                'zone_type_id' => (string) data_get($item, 'zone_type_id'),
                'name' => (string) data_get($item, 'name', 'Vehicle'),
                'total' => (float) data_get($item, 'total', 0),
                'currency' => (string) data_get($item, 'currency', data_get($item, 'requested_currency_symbol', '')),
                'distance' => data_get($item, 'distance'),
                'distance_unit' => (string) data_get($item, 'unit_in_words', 'KM'),
                'time' => data_get($item, 'time'),
            ];
        }

        return $options;
    }

    /**
     * @return list<array{package_type_id: string, package_name: string, zone_type_id: string, vehicle_name: string, fare_amount: float, currency: string, free_distance: mixed, free_min: mixed}>
     */
    public function listRentalPackages(float $pickLat, float $pickLng): array
    {
        $zone = find_zone($pickLat, $pickLng);
        if (! $zone) {
            throw new \RuntimeException('Service is not available at this pickup location.');
        }

        $currency = $zone->serviceLocation?->currency_symbol ?? '';

        $packages = PackageType::query()
            ->active()
            ->where(function ($q) {
                $q->where('transport_type', 'delivery')->orWhere('transport_type', 'both');
            })
            ->get();

        if ($packages->isEmpty()) {
            throw new \RuntimeException('No rental packages are configured.');
        }

        $options = [];
        foreach ($packages as $package) {
            $zoneTypes = ZoneType::query()
                ->active()
                ->where('zone_id', $zone->id)
                ->whereHas('vehicleType', fn ($q) => $q->active())
                ->whereHas('zoneTypePackage', fn ($q) => $q->where('package_type_id', $package->id))
                ->orderBy('order_number')
                ->get();

            foreach ($zoneTypes as $zoneType) {
                $price = $zoneType->zoneTypePackage()->where('package_type_id', $package->id)->first();
                if (! $price) {
                    continue;
                }

                $options[] = [
                    'package_type_id' => (string) $package->id,
                    'package_name' => (string) $package->name,
                    'zone_type_id' => (string) $zoneType->id,
                    'vehicle_name' => (string) ($zoneType->vehicleType?->name ?? 'Vehicle'),
                    'fare_amount' => (float) $price->base_price,
                    'currency' => (string) $currency,
                    'free_distance' => $price->free_distance,
                    'free_min' => $price->free_min,
                ];
            }
        }

        if ($options === []) {
            throw new \RuntimeException('No rental packages available for this pickup location.');
        }

        return $options;
    }

    /**
     * @param  array{pick_lat: float, pick_lng: float, pick_address: string, drop_lat: float, drop_lng: float, drop_address: string, zone_type_id: string, goods_type_id: string|int, goods_type_quantity: string, payment_opt?: int, rental_package_id?: string, is_later?: bool, trip_start_time?: string}  $input
     */
    public function createRide(User $user, array $input): RideRequest
    {
        $zoneType = ZoneType::query()->with(['zone.serviceLocation', 'vehicleType'])->find($input['zone_type_id']);
        if (! $zoneType) {
            throw new \RuntimeException('Selected vehicle type is invalid.');
        }

        if (blank($input['goods_type_id'] ?? null)) {
            throw new \RuntimeException('Goods type is required for delivery bookings.');
        }

        if (blank($input['goods_type_quantity'] ?? null)) {
            throw new \RuntimeException('Goods quantity is required for delivery bookings.');
        }

        $serviceLocation = $zoneType->zone->serviceLocation;
        $unit = $zoneType->zone->unit;

        $route = MapProviderFactory::active()->directions(
            (float) $input['pick_lat'],
            (float) $input['pick_lng'],
            (float) $input['drop_lat'],
            (float) $input['drop_lng'],
        );

        $isRental = filled($input['rental_package_id'] ?? null);
        $isLater = (bool) ($input['is_later'] ?? false);

        request()->merge(array_filter([
            'pick_lat' => $input['pick_lat'],
            'pick_lng' => $input['pick_lng'],
            'drop_lat' => $input['drop_lat'],
            'drop_lng' => $input['drop_lng'],
            'pick_address' => $input['pick_address'],
            'drop_address' => $input['drop_address'],
            'vehicle_type' => $zoneType->id,
            'transport_type' => 'delivery',
            'ride_type' => 1,
            'payment_opt' => $input['payment_opt'] ?? PaymentType::CASH,
            'distance' => $route?->distanceMeters,
            'duration' => $route?->durationMinutes(),
            'poly_line' => $route?->encodedPolyline,
            'rental_pack_id' => $isRental ? $input['rental_package_id'] : null,
        ], fn ($value) => $value !== null));

        $metaQuery = RequestMeta::where('user_id', $user->id);
        if ($metaQuery->exists()) {
            $existingId = $metaQuery->pluck('request_id')->first();
            if ($existingId) {
                RideRequest::where('id', $existingId)->update([
                    'is_cancelled' => 1,
                    'cancel_method' => 1,
                    'cancelled_at' => date('Y-m-d H:i:s'),
                ]);
            }
            $metaQuery->delete();
        }

        if (blank($user->ride_otp)) {
            $user->ride_otp = rand(1111, 9999);
        }
        $user->timezone = $serviceLocation->timezone;
        $user->save();

        $etaResult = json_decode(fractal($zoneType, new EtaTransformer)->toJson());

        $requestNumber = 'REQ_'.Carbon::now()->timestamp.rand(0, 99);

        $params = [
            'request_number' => $requestNumber,
            'user_id' => $user->id,
            'zone_type_id' => $zoneType->id,
            'payment_opt' => $input['payment_opt'] ?? PaymentType::CASH,
            'unit' => (string) $unit,
            'requested_currency_code' => $serviceLocation->currency_code,
            'requested_currency_symbol' => $serviceLocation->currency_symbol,
            'service_location_id' => $serviceLocation->id,
            'timezone' => $serviceLocation->timezone,
            'ride_otp' => $user->ride_otp,
            'poly_line' => $route?->encodedPolyline,
            'total_time' => data_get($etaResult, 'data.time'),
            'total_distance' => data_get($etaResult, 'data.distance'),
            'is_surge_applied' => data_get($etaResult, 'data.is_surge_applied'),
            'is_trip_meter' => data_get($etaResult, 'data.fixed_fare'),
            'offerred_ride_fare' => 0,
            'transport_type' => 'delivery',
            'goods_type_id' => $input['goods_type_id'],
            'goods_type_quantity' => $input['goods_type_quantity'],
            'request_eta_amount' => data_get($etaResult, 'data.total'),
            'company_key' => $user->company_key,
            'if_dispatch' => false,
            'on_search' => false,
            'is_parcel' => 1,
            'parcel_type' => 'Send Parcel',
            'paid_at' => 'Sender',
        ];

        if ($isRental) {
            $params['is_rental'] = true;
            $params['rental_package_id'] = $input['rental_package_id'];
        }

        if ($isLater) {
            $params['is_later'] = true;
            $params['trip_start_time'] = $input['trip_start_time'];
            $params['on_search'] = false;
        }

        return DB::transaction(function () use ($params, $input, $etaResult, $user, $serviceLocation, $zoneType, $isLater) {
            /** @var RideRequest $ride */
            $ride = RideRequest::query()->create($params);

            RideEventLogger::log(
                $ride->id,
                'requested',
                'whatsapp',
                (int) $user->id,
                ['transport_type' => 'delivery', 'source' => 'whatsapp']
            );

            $this->storeEta($ride, $etaResult);

            $ride->requestPlace()->create([
                'pick_lat' => $input['pick_lat'],
                'pick_lng' => $input['pick_lng'],
                'drop_lat' => $input['drop_lat'],
                'drop_lng' => $input['drop_lng'],
                'pick_address' => $input['pick_address'],
                'drop_address' => $input['drop_address'],
            ]);

            try {
                $this->database->getReference('requests/'.$ride->id)->update([
                    'request_id' => $ride->id,
                    'request_number' => $ride->request_number,
                    'service_location_id' => $serviceLocation->id,
                    'user_id' => $ride->user_id,
                    'pick_address' => $input['pick_address'],
                    'drop_address' => $input['drop_address'],
                    'active' => 1,
                    'date' => $isLater ? $ride->trip_start_time : ($ride->converted_created_at ?? null),
                    'updated_at' => FirebaseDatabase::SERVER_TIMESTAMP,
                ]);
            } catch (Throwable $e) {
                Log::channel('whatsapp')->warning('Firebase request write failed', [
                    'request_id' => $ride->id,
                    'error' => $e->getMessage(),
                ]);
            }

            if (! $isLater) {
                try {
                    Log::channel('activity')->info(['Fetching nearest drivers' => 'WhatsAppDeliveryBooking']);
                    $this->fetchDriversFromFirebase($ride->fresh(), $this->database);
                } catch (Throwable $e) {
                    Log::channel('whatsapp')->warning('Driver fetch failed after WhatsApp delivery create', [
                        'request_id' => $ride->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if (get_settings('enable_peak_zone_feature') == 1) {
                try {
                    dispatch(new \App\Jobs\ValidateAndGeneratePeakZone(
                        $input['pick_lat'],
                        $input['pick_lng'],
                        $zoneType->zone_id,
                        $serviceLocation->timezone ?: config('app.timezone')
                    ));
                } catch (Throwable $e) {
                    // non-fatal
                }
            }

            return $ride->fresh(['requestPlace', 'zoneType.vehicleType', 'userDetail']);
        });
    }
}
