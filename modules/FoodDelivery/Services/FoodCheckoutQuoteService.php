<?php

namespace Modules\FoodDelivery\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Support\FoodGeo;

/**
 * @group Food-Service-Checkout-Quote
 *
 * Preview cart totals, promo, and payment constraints for API / user-web checkout.
 */
class FoodCheckoutQuoteService
{
    /**
     * FoodCheckoutQuoteService constructor.
     *
     * @param FoodCartService $cartService
     * @param MenuPricingService $pricing
     * @param LocationSessionService $location
     * @param FoodPromoCodeService $promoService
     * @param FoodCancellationFeeDueService $feeDues
     */
    public function __construct(
        private readonly FoodCartService $cartService,
        private readonly MenuPricingService $pricing,
        private readonly LocationSessionService $location,
        private readonly FoodPromoCodeService $promoService,
        private readonly FoodCancellationFeeDueService $feeDues,
    ) {}

    /**
     * Build a checkout quote (fees, promo, COD constraints) without placing an order.
     *
     * @param  array{
     *   delivery_lat?: float|null,
     *   delivery_lng?: float|null,
     *   delivery_address?: string|null,
     *   promo_code?: string|null
     * }  $payload
     * @return array<string, mixed>
     */
    public function quote(User $user, array $payload = []): array
    {
        $summary = $this->cartService->getCartSummary($user);

        if (! $summary['cart'] || $summary['items']->isEmpty()) {
            throw ValidationException::withMessages([
                'cart' => 'Your cart is empty.',
            ]);
        }

        $store = $summary['cart']->store;

        if (! $store) {
            throw ValidationException::withMessages([
                'cart' => 'Restaurant not found for this cart.',
            ]);
        }

        // Always read the latest store profile (min order, fees, etc.).
        $store = FoodStore::query()->find($store->id) ?? $store;

        $pricedLines = $this->buildPricedLinesFromCart($summary['items']);
        $deliveryLocation = $this->resolveDeliveryLocation($payload);
        $totals = $this->pricing->calculateOrderTotals($store, $pricedLines, FoodOrderType::Delivery, $deliveryLocation);

        $promoMessage = null;
        if (! empty($payload['promo_code'])) {
            $cartLinesForPromo = array_map(fn ($line) => [
                'menu_item_id' => (int) $line['menu_item']->id,
                'category_id' => (int) ($line['menu_item']->food_menu_category_id ?? 0),
                'line_total' => (float) $line['line_total'],
            ], $pricedLines);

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


        // Opportunistically settle dues when wallet already has enough balance.
        $this->feeDues->settleFromWallet($user);
        $paymentConstraints = $this->feeDues->paymentConstraints($user);

        return [
            'subtotal' => (float) $totals['subtotal'],
            'delivery_fee' => (float) $totals['delivery_fee'],
            'service_tax' => (float) $totals['service_tax'],
            'convenience_fee' => (float) $totals['convenience_fee'],
            'discount' => (float) ($totals['discount'] ?? 0),
            'total' => (float) $totals['total'],
            'min_order_value' => $store->resolvedMinimumOrderValue(),
            'promo_message' => $promoMessage,
            'delivery_address' => $deliveryLocation['address'] ?? null,
            'delivery_lat' => $deliveryLocation['lat'],
            'delivery_lng' => $deliveryLocation['lng'],
            'store' => $this->transformStore($store, $deliveryLocation),
            'cancellation_fee_due' => $paymentConstraints['outstanding_amount'],
            'cash_allowed' => $paymentConstraints['cash_allowed'],
            'cash_block_message' => $paymentConstraints['cash_block_message'],
        ];
    }

    /**
     * Store payload for quote responses, including ETA when coords are known.
     *
     * @param  array{lat?: float, lng?: float, address?: ?string}|null  $deliveryLocation
     * @return array<string, mixed>
     */
    public function transformStore(FoodStore $store, ?array $deliveryLocation = null): array
    {
        $estimatedMins = null;

        if ($deliveryLocation
            && isset($deliveryLocation['lat'], $deliveryLocation['lng'])
            && $store->latitude !== null
            && $store->longitude !== null) {
            $distance = FoodGeo::distanceKm(
                (float) $deliveryLocation['lat'],
                (float) $deliveryLocation['lng'],
                (float) $store->latitude,
                (float) $store->longitude
            );
            $estimatedMins = FoodGeo::estimateDeliveryMinutes(
                $distance,
                (int) ($store->preparation_time_mins ?? 0)
            );
        }

        return [
            'id' => $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'logo_url' => $store->logo_url,
            'address' => $store->address,
            'phone' => $store->phone,
            'latitude' => $store->latitude !== null ? (float) $store->latitude : null,
            'longitude' => $store->longitude !== null ? (float) $store->longitude : null,
            'estimated_delivery_mins' => $estimatedMins,
            'rating' => $store->rating !== null ? (float) $store->rating : null,
            // Raw store setting (null = use platform default).
            'minimum_order_value' => $store->minimum_order_value !== null
                ? (float) $store->minimum_order_value
                : null,
            // Effective value used for cart/checkout validation.
            'min_order_value' => $store->resolvedMinimumOrderValue(),
        ];
    }

    /**
     * Prefer payload coords; fall back to session/headers or zero coords.
     *
     * @param  array{
     *   delivery_lat?: float|null,
     *   delivery_lng?: float|null,
     *   delivery_address?: string|null
     * }  $payload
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
            return [
                'lat' => (float) $resolved['lat'],
                'lng' => (float) $resolved['lng'],
                'address' => $resolved['address'] ?? null,
            ];
        }

        return [
            'lat' => 0.0,
            'lng' => 0.0,
            'address' => null,
        ];
    }

    /**
     * Convert cart items into priced lines for totals/promo evaluation.
     *
     * @param  iterable<\Modules\FoodDelivery\Models\FoodCartItem>  $items
     * @return array<int, array{
     *   menu_item: MenuItem,
     *   quantity: int,
     *   variations: array,
     *   unit_price: float,
     *   line_total: float
     * }>
     */
    private function buildPricedLinesFromCart(iterable $items): array
    {
        $lines = [];

        foreach ($items as $line) {
            $menuItem = $line->menuItem;
            $variations = $line->variations ?? [];
            $unitPrice = (float) ($line->unit_price ?? $this->pricing->calculateUnitPrice($menuItem, $variations));
            $quantity = (int) $line->quantity;

            $lines[] = [
                'menu_item' => $menuItem,
                'quantity' => $quantity,
                'variations' => $variations,
                'unit_price' => $unitPrice,
                'line_total' => round($unitPrice * $quantity, 2),
            ];
        }

        return $lines;
    }
}
