<?php

namespace Modules\Ecommerce\Services;

use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-Tracking
 *
 * What the customer's "track this package" screen needs for ONE package: where the seller and the customer are, which
 * stage it is in and, while a courier is on it, who (first name, vehicle) and which Firebase node holds the live position.
 * The position itself is never stored or relayed here: the driver app publishes it and the customer app reads it.
 *
 * Privacy: the courier is named only from the moment one is assigned until the package is delivered or the job ends;
 * never a surname, phone number or earnings. Before that and after, there is no courier in the payload at all.
 */
class EcommerceTrackingService
{
    /** How often the app should ask again while a courier is on the package, and while it is not yet. */
    public const POLL_ACTIVE_SECONDS = 20;

    public const POLL_IDLE_SECONDS = 45;

    public function __construct(private readonly EcommerceShipmentEstimator $estimator, private readonly EcommerceTrackingRouteService $routes)
    {
    }

    /**
     * @param  array{lat: float, lng: float}|null  $courierAt  the courier's position as the app last saw it (for the road route)
     * @return array<string, mixed>
     */
    public function build(EcommerceSubOrder $sub, ?array $courierAt = null): array
    {
        $sub->loadMissing(['order', 'store']);
        $state = $this->state($sub->status);
        $trackable = in_array($state, ['to_seller', 'to_customer'], true);

        return [
            'sub_order_id' => $sub->id,
            'state' => $state,
            'trackable' => $trackable,
            'status' => $sub->status->value,
            'status_label' => $sub->status->label(),
            'seller' => [
                'name' => $sub->store?->name,
                'lat' => $sub->store?->latitude !== null ? (float) $sub->store->latitude : null,
                'lng' => $sub->store?->longitude !== null ? (float) $sub->store->longitude : null,
            ],
            'destination' => [
                'address' => $sub->order?->delivery_address,
                'lat' => $sub->order?->delivery_latitude !== null ? (float) $sub->order->delivery_latitude : null,
                'lng' => $sub->order?->delivery_longitude !== null ? (float) $sub->order->delivery_longitude : null,
            ],
            'courier' => $trackable ? $this->courier($sub) : null,
            'estimated_delivery_at' => $this->estimator->shown($sub)?->toIso8601String(),
            'running_late' => $this->estimator->runningLate($sub),
            // The code the courier asks for at the door: only while the package is on its way and the code is on.
            'delivery_code' => $state === 'to_customer' && $sub->delivery_code && EcommerceCourierService::deliveryCodeEnabled() ? $sub->delivery_code : null,
            // What the app needs to say "about N minutes away" the same way the estimate was worked out.
            'eta' => [
                'minutes_per_km' => (float) (get_settings('ecommerce_eta_minutes_per_km') ?: EcommerceDeliveryEstimateService::DEFAULT_MINUTES_PER_KM),
                'road_factor' => max(1.0, (float) (get_settings('ecommerce_estimate_road_factor') ?: EcommerceShipmentEstimator::DEFAULT_ROAD_FACTOR)),
            ],
            // The road path of the current leg, or null (then the app draws a straight line).
            'route' => $this->routes->forLeg($sub, $state, $courierAt),
            'poll_seconds' => $trackable ? self::POLL_ACTIVE_SECONDS : self::POLL_IDLE_SECONDS,
        ];
    }

    /** preparing | finding_courier | to_seller | to_customer | delivered | not_trackable */
    public function state(Status $status): string
    {
        return match ($status) {
            Status::PendingPayment, Status::Placed, Status::SellerConfirmed, Status::Packed => 'preparing',
            Status::AwaitingCourier, Status::CourierUnavailable => 'finding_courier',
            Status::CourierAssigned => 'to_seller',
            Status::OutForDelivery => 'to_customer',
            Status::Delivered => 'delivered',
            default => 'not_trackable',
        };
    }

    /** @return array{id: int, first_name: ?string, vehicle_icon: string}|null */
    private function courier(EcommerceSubOrder $sub): ?array
    {
        if (! $sub->courier_order_id || ! class_exists(\Modules\Courier\Models\CourierOrder::class)) {
            return null;
        }
        $job = \Modules\Courier\Models\CourierOrder::query()->with('driver')->find($sub->courier_order_id, ['id', 'claimed_by_driver_id']);
        $driver = $job?->driver;
        if (! $driver) {
            return null;
        }

        return [
            'id' => (int) $driver->id,
            'first_name' => explode(' ', trim((string) $driver->name))[0] ?: null,
            'vehicle_icon' => $this->vehicleIcon($driver),
        ];
    }

    private function vehicleIcon($driver): string
    {
        try {
            return (string) ($driver->vehicleType?->icon ?: 'bike');
        } catch (\Throwable) {
            return 'bike';
        }
    }
}
