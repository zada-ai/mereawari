<?php

namespace Modules\Courier\Services;

use App\Models\Admin\Driver;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPoolSkip;

/**
 * @group Courier-Service-Pool-Diagnostics
 *
 * Explains, check by check, why a pooled job is or is not on a driver's Offers list. Mirrors the
 * conditions in {@see CourierPoolService::poolFor()}; if you change one, change the other.
 */
class CourierPoolDiagnostics
{
    public function __construct(
        private readonly CourierSettingsService $settings,
        private readonly CourierDriverEligibilityService $eligibility,
        private readonly CourierQuoteService $geo,
    ) {
    }

    /** @return list<array{check: string, ok: bool, detail: string}> */
    public function explain(CourierOrder $order, Driver $driver, ?float $lat = null, ?float $lng = null): array
    {
        $rows = [];
        $add = function (string $check, bool $ok, string $detail) use (&$rows) {
            $rows[] = ['check' => $check, 'ok' => $ok, 'detail' => $detail];
        };

        // The job
        $add('Job is in the pool', $order->status === CourierOrderStatus::Pooled->value,
            "status is '{$order->status}'".($order->status === CourierOrderStatus::Placed->value ? ' (a scheduled job is published shortly before its time; run courier:expire-pool)' : ''));
        $add('Nobody has claimed it', $order->claimed_by_driver_id === null, $order->claimed_by_driver_id ? "claimed by driver #{$order->claimed_by_driver_id}" : 'unclaimed');
        $notExpired = $order->pool_expires_at === null || $order->pool_expires_at->isFuture();
        $add('Pool time has not run out', $notExpired, $order->pool_expires_at
            ? 'expires '.$order->pool_expires_at->toDateTimeString().($notExpired ? '' : ' (already past; unclaimed jobs expire after '.$this->settings->poolExpiryMinutes().' min)')
            : 'no expiry');
        $add('Pickup position was recorded', $order->pickup_lat !== null && $order->pickup_lng !== null,
            $order->pickup_lat !== null ? "pickup {$order->pickup_lat}, {$order->pickup_lng}" : 'pickup_lat/lng empty: the job was never published to the pool');

        // The driver
        $add('Driver is active and approved', (bool) $driver->active && (bool) $driver->approve, 'active='.(int) $driver->active.' approve='.(int) $driver->approve);
        $add("Driver's transport type is delivery or both", in_array(strtolower((string) $driver->transport_type), ['delivery', 'both'], true), "transport_type='{$driver->transport_type}'");
        $add('Driver has switched on courier jobs', (bool) $driver->accepts_courier_delivery, 'accepts_courier_delivery='.(int) $driver->accepts_courier_delivery.' (the toggle in the app)');
        $add('Courier is shown on the driver app', (int) get_settings('courier_show_on_driver_app') === 1, 'courier_show_on_driver_app='.var_export(get_settings('courier_show_on_driver_app'), true));
        $allowed = $this->eligibility->eligibleVehicleTypeIds();
        $add('Driver vehicle type may take courier jobs', $this->eligibility->isVehicleTypeEligible((string) $driver->vehicle_type),
            "vehicle_type='{$driver->vehicle_type}', allowed: ".($allowed === [] ? 'all types' : implode(',', $allowed)));
        $add('Job accepts this vehicle type', $order->vehicle_type_id === null || (string) $order->vehicle_type_id === (string) $driver->vehicle_type,
            $order->vehicle_type_id === null ? 'job takes any vehicle' : "job needs vehicle type '{$order->vehicle_type_id}', driver has '{$driver->vehicle_type}'");
        $skipped = CourierPoolSkip::query()->where('driver_id', $driver->id)->where('courier_order_id', $order->id)->exists();
        $add('Driver has not skipped it', ! $skipped, $skipped ? 'the driver tapped Skip on this job' : 'not skipped');

        // Where the phone is
        $radius = (float) ($order->pool_radius_km ?? $this->settings->poolMaxRadiusKm());
        if ($lat === null || $lng === null || $order->pickup_lat === null) {
            $add('Phone is within the pool radius', false, "pool radius is {$radius} km; pass --lat and --lng (where the driver's phone is) to check");
        } else {
            $km = round($this->geo->haversineKm($lat, $lng, (float) $order->pickup_lat, (float) $order->pickup_lng), 2);
            $add('Phone is within the pool radius', $km <= $radius, "phone is {$km} km from the pickup; pool radius is {$radius} km");
        }

        return $rows;
    }
}
