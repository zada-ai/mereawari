<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\Schema;
use Modules\Ecommerce\Exceptions\EcommerceShippingException;

/**
 * @group Ecommerce-Service-Shipping
 *
 * Prices one seller's parcel for delivery using the Courier module's rate card (zone pricing and
 * size tiers). This is the single seam to Courier at checkout: it only quotes, no Courier job is
 * created. When the Courier module is not installed or has no rate for the zone, it says so with
 * a stable code instead of guessing a fee.
 */
class EcommerceShippingQuoter
{
    /**
     * @param  array{lat: float, lng: float}  $pickup
     * @param  array{lat: float, lng: float}  $dropoff
     * @param  array{weight_kg?: float, length_cm?: float, width_cm?: float, height_cm?: float}  $parcel
     * @return array{fee: float, size_tier_id: ?int, distance_km: float, driver_amount: float}
     *
     * @throws EcommerceShippingException
     */
    public function quote(array $pickup, array $dropoff, array $parcel, ?string $zoneId): array
    {
        $quoteService = \Modules\Courier\Services\CourierQuoteService::class;

        if (! class_exists($quoteService) || ! Schema::hasTable('courier_pricing_rules')) {
            throw new EcommerceShippingException('shipping_unavailable', 'Delivery is not available right now.');
        }

        try {
            $quote = app($quoteService)->quote([
                'stops' => [
                    ['type' => 'pickup', 'latitude' => $pickup['lat'], 'longitude' => $pickup['lng']],
                    ['type' => 'dropoff', 'latitude' => $dropoff['lat'], 'longitude' => $dropoff['lng']],
                ],
                'parcels' => [$parcel],
                'zone_id' => $zoneId,
            ]);
        } catch (\Modules\Courier\Exceptions\CourierException $e) {
            throw new EcommerceShippingException(
                match ($e->errorCode) {
                    'parcel_too_large' => 'parcel_too_large',
                    default => 'shipping_unavailable',
                },
                $e->errorCode === 'parcel_too_large'
                    ? 'This seller\'s items are too large to deliver together.'
                    : 'Delivery is not available for this seller right now.'
            );
        }

        return [
            'fee' => round((float) $quote['total_price'], 2),
            'size_tier_id' => $quote['parcel_size_tier_ids'][0] ?? null,
            'distance_km' => (float) ($quote['distance_km'] ?? 0),
            // What the courier job will pay its driver; kept on the sub-order so the job is created at this price.
            'driver_amount' => round((float) ($quote['driver_amount'] ?? 0), 2),
        ];
    }
}
