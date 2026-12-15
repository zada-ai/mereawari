<?php

namespace Modules\Pharmacy\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\Enums\PharmacyOrderType;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Support\PharmacyGeo;

/**
 * @group Pharmacy-Service-Checkout-Quote
 *
 * Preview cart totals for the API before placing an order.
 */
class PharmacyCheckoutQuoteService
{
    public function __construct(
        private readonly PharmacyCartService $cartService,
        private readonly PharmacyPricingService $pricing,
        private readonly LocationSessionService $location,
        private readonly PharmacyPromoCodeService $promoService,
    ) {
    }

    /**
     * @param  array{delivery_lat?: float|null, delivery_lng?: float|null, delivery_address?: string|null, promo_code?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function quote(User $user, array $payload = []): array
    {
        $summary = $this->cartService->getCartSummary($user);

        if (! $summary['cart'] || $summary['items']->isEmpty()) {
            throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
        }

        $store = $summary['cart']->store;
        if (! $store) {
            throw ValidationException::withMessages(['cart' => 'Store not found for this cart.']);
        }

        $store = PharmacyStore::query()->find($store->id) ?? $store;

        $pricedLines = $this->buildPricedLinesFromCart($summary['items']);
        $deliveryLocation = $this->resolveDeliveryLocation($payload);
        $totals = $this->pricing->calculateOrderTotals($store, $pricedLines, PharmacyOrderType::Delivery, $deliveryLocation);

        $cartLinesForPromo = array_map(static fn (array $line) => [
            'product_id' => $line['product']->id,
            'category_id' => $line['product']->pharmacy_category_id,
            'line_total' => $line['line_total'],
        ], $pricedLines);

        $promoMessage = null;
        if (! empty($payload['promo_code'])) {
            $promoResult = $this->promoService->validate(
                $payload['promo_code'],
                $user->id,
                $store->id,
                $totals['subtotal'],
                $cartLinesForPromo
            );
            $totals['discount'] = $promoResult['discount_amount'];
            $totals['total'] = round($totals['total'] - $promoResult['discount_amount'], 2);
            $promoMessage = $promoResult['message'];
        }

        return [
            'subtotal' => (float) $totals['subtotal'],
            'delivery_fee' => (float) $totals['delivery_fee'],
            'service_tax' => (float) $totals['service_tax'],
            'convenience_fee' => (float) $totals['convenience_fee'],
            'discount' => (float) $totals['discount'],
            'total' => (float) $totals['total'],
            'promo_message' => $promoMessage,
            'has_prescription_items' => collect($pricedLines)->contains(fn (array $line) => (bool) $line['product']->requires_prescription),
            'min_order_value' => $store->resolvedMinimumOrderValue(),
            'delivery_address' => $deliveryLocation['address'] ?? null,
            'delivery_lat' => $deliveryLocation['lat'],
            'delivery_lng' => $deliveryLocation['lng'],
            'store' => $this->transformStore($store, $deliveryLocation),
        ];
    }

    /**
     * @param  array{lat?: float, lng?: float, address?: ?string}|null  $deliveryLocation
     * @return array<string, mixed>
     */
    public function transformStore(PharmacyStore $store, ?array $deliveryLocation = null): array
    {
        $estimatedMins = null;

        if ($deliveryLocation && isset($deliveryLocation['lat'], $deliveryLocation['lng']) && $store->latitude !== null && $store->longitude !== null) {
            $distance = PharmacyGeo::distanceKm(
                (float) $deliveryLocation['lat'],
                (float) $deliveryLocation['lng'],
                (float) $store->latitude,
                (float) $store->longitude
            );
            $estimatedMins = PharmacyGeo::estimateDeliveryMinutes($distance, (int) ($store->preparation_time_mins ?? 0));
        }

        return [
            'id' => $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'logo_url' => $store->logo_url,
            'address' => $store->address,
            'latitude' => $store->latitude !== null ? (float) $store->latitude : null,
            'longitude' => $store->longitude !== null ? (float) $store->longitude : null,
            'estimated_delivery_mins' => $estimatedMins,
            'rating' => $store->rating !== null ? (float) $store->rating : null,
            'min_order_value' => $store->resolvedMinimumOrderValue(),
        ];
    }

    /**
     * @param  array{delivery_lat?: float|null, delivery_lng?: float|null, delivery_address?: string|null}  $payload
     * @return array{lat: float, lng: float, address?: ?string}
     */
    private function resolveDeliveryLocation(array $payload): array
    {
        if (isset($payload['delivery_lat'], $payload['delivery_lng'])) {
            return [
                'lat' => (float) $payload['delivery_lat'],
                'lng' => (float) $payload['delivery_lng'],
                'address' => $payload['delivery_address'] ?? null,
            ];
        }

        $resolved = $this->location->resolve();

        if ($resolved !== null) {
            return ['lat' => (float) $resolved['lat'], 'lng' => (float) $resolved['lng'], 'address' => $resolved['address'] ?? null];
        }

        return ['lat' => 0.0, 'lng' => 0.0, 'address' => null];
    }

    /**
     * @param  iterable<\Modules\Pharmacy\Models\PharmacyCartItem>  $items
     * @return array<int, array{product: PharmacyProduct, quantity: int, unit_price: float, line_total: float}>
     */
    private function buildPricedLinesFromCart(iterable $items): array
    {
        $lines = [];

        foreach ($items as $line) {
            $unitPrice = (float) ($line->unit_price ?? $this->pricing->unitPrice($line->product));
            $quantity = (int) $line->quantity;

            $lines[] = [
                'product' => $line->product,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => round($unitPrice * $quantity, 2),
            ];
        }

        return $lines;
    }
}
