<?php

namespace Modules\FoodDelivery\Services;

use Modules\FoodDelivery\Models\FoodOrder;

/**
 * @group Food-Service-Order-Tracking
 *
 * Driver/trip tracking payloads for customer API order tracking screens.
 */
class FoodOrderTrackingService
{
    /**
     * Linked trip driver/vehicle snapshot for live tracking, or null if none.
     *
     * @return array<string, mixed>|null
     */
    public function buildTracking(FoodOrder $order): ?array
    {
        if (! $order->request_id) {
            return null;
        }

        $trip = $order->relationLoaded('trip')
            ? $order->trip
            : $order->trip()->with(['driverDetail.user', 'driverDetail.vehicleType'])->first();

        if (! $trip) {
            return null;
        }

        $driver = $trip->driverDetail;
        $vehicleIcon = 'car';

        if ($driver) {
            if ($driver->relationLoaded('vehicleType') && $driver->vehicleType) {
                $vehicleIcon = (string) ($driver->vehicleType->icon ?: 'car');
            } elseif ($driver->vehicle_type) {
                $vehicleType = $driver->vehicleType()->first();
                $vehicleIcon = (string) ($vehicleType?->icon ?: 'car');
            }
        }

        return [
            'request_id' => (string) $order->request_id,
            'driver_id' => $trip->driver_id ? (int) $trip->driver_id : null,
            'driver_name' => $driver?->name,
            'driver_mobile' => $driver?->mobile ?? $driver?->user?->mobile,
            'driver_image' => $driver?->user?->profile_picture,
            'vehicle_type_icon' => $vehicleIcon,
            'trip_arrived' => (bool) $trip->is_driver_arrived,
            'trip_started' => (bool) $trip->is_trip_start,
            'is_cancelled' => (bool) $trip->is_cancelled,
            'pick_lat' => $trip->pick_lat !== null ? (float) $trip->pick_lat : null,
            'pick_lng' => $trip->pick_lng !== null ? (float) $trip->pick_lng : null,
            'drop_lat' => $trip->drop_lat !== null ? (float) $trip->drop_lat : null,
            'drop_lng' => $trip->drop_lng !== null ? (float) $trip->drop_lng : null,
        ];
    }

    /**
     * Full tracking API response: order status, OTP, store, and driver tracking.
     *
     * @return array<string, mixed>
     */
    public function transformTrackingResponse(FoodOrder $order): array
    {
        $order->loadMissing(['store', 'trip.driverDetail.user', 'trip.driverDetail.vehicleType']);

        return [
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status?->value ?? (string) $order->status,
            'status_label' => $order->status?->label() ?? (string) $order->status,
            'request_id' => $order->request_id,
            'delivery_lat' => $order->delivery_lat !== null ? (float) $order->delivery_lat : null,
            'delivery_lng' => $order->delivery_lng !== null ? (float) $order->delivery_lng : null,
            'delivery_address' => $order->delivery_address,
            'otp' => $order->otp,
            'tracking' => $this->buildTracking($order),
            'store' => $order->store ? [
                'id' => $order->store->id,
                'name' => $order->store->name,
                'slug' => $order->store->slug,
                'logo_url' => $order->store->logo_url,
                'address' => $order->store->address,
                'phone' => $order->store->phone,
                'latitude' => $order->store->latitude !== null ? (float) $order->store->latitude : null,
                'longitude' => $order->store->longitude !== null ? (float) $order->store->longitude : null,
            ] : null,
        ];
    }
}
