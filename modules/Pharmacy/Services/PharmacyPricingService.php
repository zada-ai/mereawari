<?php

namespace Modules\Pharmacy\Services;

use App\Support\Geo\DeliveryFeeCalculator;
use Modules\Pharmacy\Enums\PharmacyOrderType;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * Pharmacy unit pricing and order totals. Much simpler than Food's MenuPricingService —
 * no variant groups/addons, just a flat product price (with optional discount).
 */
class PharmacyPricingService
{
    public function unitPrice(PharmacyProduct $product): float
    {
        return round((float) $product->effective_price, 2);
    }

    /**
     * @param  array<int, array{product: PharmacyProduct, quantity: int, unit_price: float, line_total: float}>  $lines
     * @return array{subtotal: float, delivery_fee: float, service_tax: float, convenience_fee: float, discount: float, total: float, store_price: float}
     */
    public function calculateOrderTotals(PharmacyStore $store, array $lines, PharmacyOrderType $orderType, ?array $deliveryLocation = null): array
    {
        $subtotal = round(collect($lines)->sum('line_total'), 2);
        $deliveryFee = $orderType->chargesDeliveryFee() ? $this->resolveDeliveryFee($store, $deliveryLocation) : 0.0;

        $serviceTaxPercent = (float) (get_settings('service_tax_for_pharmacy') ?: 0);
        $serviceTax = round($subtotal * ($serviceTaxPercent / 100), 2);

        $convenienceFeeSetting = (float) (get_settings('pharmacy_convenience_fee') ?: 0);
        $convenienceFeeType = (int) (get_settings('pharmacy_convenience_fee_type') ?: 0);
        $convenienceFee = $convenienceFeeType === 1
            ? round($subtotal * ($convenienceFeeSetting / 100), 2)
            : round($convenienceFeeSetting, 2);

        $total = round($subtotal + $deliveryFee + $serviceTax + $convenienceFee, 2);

        return [
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'service_tax' => $serviceTax,
            'convenience_fee' => $convenienceFee,
            'discount' => 0.0,
            'total' => $total,
            'store_price' => $subtotal,
        ];
    }

    /** @param  array{lat?: float|null, lng?: float|null}|null  $deliveryLocation */
    private function resolveDeliveryFee(PharmacyStore $store, ?array $deliveryLocation): float
    {
        $distanceKm = DeliveryFeeCalculator::distanceBetween(
            $store->latitude !== null ? (float) $store->latitude : null,
            $store->longitude !== null ? (float) $store->longitude : null,
            isset($deliveryLocation['lat']) ? (float) $deliveryLocation['lat'] : null,
            isset($deliveryLocation['lng']) ? (float) $deliveryLocation['lng'] : null,
        );

        return DeliveryFeeCalculator::forStore($store, 'pharmacy', $distanceKm);
    }
}
