<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Ecommerce\Exceptions\EcommerceCheckoutException;
use Modules\Ecommerce\Exceptions\EcommerceShippingException;
use Modules\Ecommerce\Models\EcommerceCart;
use Modules\Ecommerce\Models\EcommerceCartItem;

/**
 * @group Ecommerce-Service-CheckoutQuote
 *
 * Prices the whole cart for one delivery address: per seller items, tax, shipping (Courier rate card,
 * free above the seller's threshold), handling fee, commission and seller net. Nothing is saved.
 *
 * The result carries a `quote_token`, a hash of everything the customer is agreeing to (lines, prices,
 * shipping, totals). Placement recomputes the quote and refuses with a fresh one if the token differs,
 * so nobody pays an amount they have not seen.
 *
 * Money rules: prices are tax-exclusive; tax = items x `service_tax_for_ecommerce` %. Free shipping is
 * absorbed by the seller (`shipping_cost` keeps the real delivery cost). seller_net = items + handling
 * - commission - absorbed shipping.
 */
class EcommerceCheckoutQuoteService
{
    public function __construct(
        private readonly EcommerceCartService $cart,
        private readonly EcommerceShippingQuoter $shipping,
        private readonly EcommerceParcelService $parcels,
        private readonly EcommerceCustomerRiskService $risk,
        private readonly EcommercePromoService $promos,
        private readonly EcommerceDeliveryEstimateService $eta,
        private readonly EcommerceShipmentEstimator $estimator,
    ) {
    }

    /**
     * @param  array{lat: float, lng: float}  $delivery
     * @return array<string, mixed> includes internal `_lines` per group (stripped by present())
     *
     * @throws EcommerceCheckoutException cart_empty | cart_has_issues
     */
    public function build(User $user, array $delivery, ?string $zoneId, ?string $promoCode = null): array
    {
        $summary = $this->cart->summary($user, $zoneId);

        if ($summary['line_count'] === 0) {
            throw new EcommerceCheckoutException('cart_empty', 'Your cart is empty.');
        }
        if (! $summary['checkout_ready']) {
            $issues = [];
            foreach ($summary['groups'] as $group) {
                foreach ($group['items'] as $row) {
                    if ($row['status'] !== EcommerceCartService::LINE_OK) {
                        $issues[] = [
                            'code' => $row['status'],
                            'message' => ($row['name'] ?? 'An item').' cannot be ordered right now.',
                            'seller_id' => $group['seller']['id'],
                            'line_id' => $row['id'],
                        ];
                    }
                }
            }
            throw new EcommerceCheckoutException('cart_has_issues', 'Some items in your cart need attention.', $issues);
        }

        $cart = EcommerceCart::query()->where('user_id', $user->id)->first();
        $lines = $cart->items()->with([
            'variant.optionValues',
            'variant.product.category.parent',
            'variant.product.images',
            'store',
        ])->orderBy('id')->get();

        $taxPercent = max((float) get_settings('service_tax_for_ecommerce'), 0);

        $groups = [];
        foreach ($lines->groupBy('ecommerce_store_id') as $storeId => $storeLines) {
            $groups[] = $this->priceGroup((int) $storeId, $storeLines, $delivery, $zoneId, $taxPercent);
        }
        [$groups, $promo] = $this->applyPromo($groups, $user->id, $promoCode);
        $groups = $this->addPlatformFee($groups);

        $placeable = collect($groups)->every(fn ($g) => $g['shipping_error'] === null && $g['minimum_order_error'] === null);
        $totals = [
            'items_total' => $this->sum($groups, 'items_total'),
            'shipping_total' => $this->sum($groups, 'shipping_fee'),
            'handling_total' => $this->sum($groups, 'handling_fee'),
            'platform_fee_total' => $this->sum($groups, 'platform_fee'),
            'tax_total' => $this->sum($groups, 'tax_total'),
            'discount_total' => $this->sum($groups, 'discount_total'),
            'grand_total' => $this->sum($groups, 'total'),
        ];

        $arrivals = array_filter(array_column($groups, 'estimated_delivery_at'));
        $quote = ['groups' => $groups, 'totals' => $totals, 'shipments' => ['count' => count($groups), 'estimated_delivery_at' => $arrivals === [] ? null : max($arrivals)], 'placeable' => $placeable, 'cod' => $this->risk->cod($user, (float) $totals['grand_total']), 'promo' => $promo];
        $quote['quote_token'] = $this->token($groups, $totals);

        return $quote;
    }

    /** The quote as the API returns it (no internal line models). */
    public function present(array $quote): array
    {
        unset($quote['promo']['_promo']);
        $quote['groups'] = array_map(function (array $group) {
            unset($group['_lines']);

            return $group;
        }, $quote['groups']);

        return $quote;
    }

    /**
     * @param  Collection<int, EcommerceCartItem>  $storeLines
     * @return array<string, mixed>
     */
    private function priceGroup(int $storeId, Collection $storeLines, array $delivery, ?string $zoneId, float $taxPercent): array
    {
        $store = $storeLines->first()->store;

        $priced = [];
        $byCategory = [];   // effective commission and return window per category: worked out once, not once per line
        foreach ($storeLines as $line) {
            $variant = $line->variant;
            $product = $variant->product;
            $category = $product->category;

            $unit = round((float) $variant->price, 2);
            $lineTotal = round($unit * $line->quantity, 2);
            $returnable = $product->effectiveIsReturnable();
            $rules = $category ? ($byCategory[$category->id] ??= ['commission' => $category->effectiveCommissionPercent(), 'window' => $category->effectiveReturnWindowDays()]) : null;
            $commissionPercent = $rules ? $rules['commission'] : (float) ($defaultCommission ??= get_settings('ecommerce_default_commission_percent'));

            $priced[] = [
                'line_id' => $line->id,
                'variant' => $variant,
                'product' => $product,
                'quantity' => $line->quantity,
                'unit_price' => $unit,
                'line_total' => $lineTotal,
                'tax_amount' => round($lineTotal * $taxPercent / 100, 2),
                'commission_percent' => $commissionPercent,
                'commission_amount' => round($lineTotal * $commissionPercent / 100, 2),
                'is_returnable' => $returnable,
                'return_window_days' => $returnable && $rules ? $rules['window'] : 0,
                'weight_grams' => $variant->weight_grams ?? $product->weight_grams,
                'name' => $product->name,
                'label' => $variant->optionLabel(),
                'sku' => $variant->sku,
                'image' => $product->images->firstWhere('ecommerce_product_variant_id', $variant->id)?->url ?? $product->image_url,
            ];
        }

        $itemsTotal = round(collect($priced)->sum('line_total'), 2);
        $taxTotal = round(collect($priced)->sum('tax_amount'), 2);
        $commission = round(collect($priced)->sum('commission_amount'), 2);
        $handling = round((float) $store->handling_fee, 2);

        $parcel = $this->parcels->build(collect($priced)->map(fn ($p) => [
            'variant' => $p['variant'], 'product' => $p['product'], 'quantity' => $p['quantity'],
        ]));

        $shippingCost = 0.0;
        $driverAmount = null;
        $sizeTierId = null;
        $distanceKm = null;
        $shippingError = null;
        if ($store->latitude === null || $store->longitude === null) {
            $shippingError = ['code' => 'shipping_unavailable', 'message' => 'Delivery is not available for this seller right now.'];
        } else {
            try {
                $rate = $this->shipping->quote(
                    ['lat' => (float) $store->latitude, 'lng' => (float) $store->longitude],
                    $delivery,
                    $parcel['parcel'],
                    $zoneId,
                );
                $shippingCost = $rate['fee'];
                $sizeTierId = $rate['size_tier_id'];
                $distanceKm = $rate['distance_km'] ?? null;
                $driverAmount = $rate['driver_amount'] ?? null;
            } catch (EcommerceShippingException $e) {
                $shippingError = ['code' => $e->errorCode, 'message' => $e->getMessage()];
            }
        }

        $arrival = $this->estimator->forNewOrder($store, (float) $delivery['lat'], (float) $delivery['lng']);
        $threshold = (float) $store->free_shipping_threshold;
        $free = $shippingError === null && $threshold > 0 && $itemsTotal >= $threshold;
        $shippingFee = $free ? 0.0 : $shippingCost;
        $absorbed = $free ? $shippingCost : 0.0;

        // A seller's own minimum wins over the marketplace one; 0 or empty means none.
        $minimum = round((float) ($store->minimum_order_value ?? 0) ?: max((float) get_settings('ecommerce_minimum_order_value'), 0), 2);
        $minimumError = $minimum > 0 && $itemsTotal < $minimum
            ? ['code' => 'minimum_order', 'message' => 'The minimum order from '.$store->name.' is '.number_format($minimum, 2).'.', 'minimum' => $minimum]
            : null;

        return [
            'seller' => [
                'id' => $storeId,
                'name' => $store->name,
                'logo_url' => $store->logo_url,
            ],
            'items' => array_map(fn ($p) => [
                'line_id' => $p['line_id'],
                'variant_id' => $p['variant']->id,
                'name' => $p['name'],
                'label' => $p['label'],
                'image_url' => $p['image'],
                'quantity' => $p['quantity'],
                'unit_price' => $p['unit_price'],
                'compare_at_price' => $p['variant']->compare_at_price !== null && (float) $p['variant']->compare_at_price > $p['unit_price'] ? (float) $p['variant']->compare_at_price : null,
                'line_total' => $p['line_total'],
            ], $priced),
            'items_total' => $itemsTotal,
            'tax_total' => $taxTotal,
            'shipping_fee' => $shippingFee,
            'shipping_cost' => $shippingCost,
            'free_shipping_applied' => $free,
            'free_shipping_threshold' => $threshold > 0 ? $threshold : null,
            'handling_fee' => $handling,
            'platform_fee' => 0.0,
            'discount_total' => 0.0,
            'minimum_order' => $minimum > 0 ? $minimum : null,
            'minimum_order_error' => $minimumError,
            'total' => round($itemsTotal + $taxTotal + $shippingFee + $handling, 2),
            'commission_amount' => $commission,
            'seller_net' => round($itemsTotal + $handling - $commission - $absorbed, 2),
            'courier_size_tier_id' => $sizeTierId,
            'courier_total_price' => $shippingError === null ? $shippingCost : null,
            'courier_driver_amount' => $driverAmount,
            'parcel_weight_grams' => $parcel['total_weight_grams'],
            'shipping_error' => $shippingError,
            // When this package should arrive (the same sum the placed package gets), and the same as minutes from now.
            'estimated_delivery_at' => $arrival?->toIso8601String(),
            'eta_mins' => $arrival === null || $shippingError !== null ? null : max(0, (int) ceil(CarbonImmutable::now()->diffInSeconds($arrival, false) / 60)),
            '_lines' => $priced,
        ];
    }

    /** The baskets as the promo rules see them: per seller, each line's product, category, value and commission rate. */
    private function promoGroups(array $groups): array
    {
        $out = [];
        foreach ($groups as $gi => $group) {
            $lines = [];
            foreach ($group['_lines'] as $li => $line) {
                $lines[] = [
                    'key' => $gi.':'.$li, 'product_id' => $line['product']->id, 'category_id' => $line['product']->ecommerce_category_id,
                    'line_total' => $line['line_total'], 'commission_percent' => $line['commission_percent'],
                ];
            }
            $out[] = ['store_id' => $group['seller']['id'], 'lines' => $lines];
        }

        return $out;
    }

    /**
     * The codes that could go with this cart, each with whether it works now and why not.
     *
     * @return list<array<string, mixed>>
     */
    public function availablePromos(User $user, array $delivery, ?string $zoneId): array
    {
        $quote = $this->build($user, $delivery, $zoneId);

        return $this->promos->listForCart($user->id, $this->promoGroups($quote['groups']));
    }

    /**
     * The cart page's "Coupons & Bank Offers": every code that could go with this cart (does it work now, and why not),
     * and the one applied right now with what it takes off. Never throws on a bad code.
     *
     * @return array{offers: list<array<string, mixed>>, applied: ?array{code: string, discount: float}}
     *
     * @throws EcommerceCheckoutException cart_empty | cart_has_issues
     */
    public function cartOffers(User $user, array $delivery, ?string $zoneId, ?string $appliedCode): array
    {
        $quote = $this->build($user, $delivery, $zoneId, $appliedCode);
        $applied = ($quote['promo']['applied'] ?? false) ? ['code' => (string) $quote['promo']['code'], 'discount' => (float) $quote['promo']['discount']] : null;
        $offers = array_map(fn (array $o) => $o + ['applied' => $applied !== null && $applied['code'] === $o['code']], $this->promos->listForCart($user->id, $this->promoGroups($quote['groups'])));

        return ['offers' => $offers, 'applied' => $applied, 'error' => $quote['promo']['error'] ?? null];
    }

    /**
     * Take a promo code off the baskets: each seller's share carries its part of the discount (their money, as in Food),
     * each line its part of that. A code that does not work leaves the prices alone and says why.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: ?array<string, mixed>}
     */
    private function applyPromo(array $groups, int $userId, ?string $code): array
    {
        if (blank($code)) {
            return [$groups, null];
        }

        $found = $this->promos->resolve($code, $userId, $this->promoGroups($groups));
        $info = ['code' => strtoupper(trim((string) $code)), 'applied' => false, 'discount' => 0.0, 'message' => null, 'error' => $found['error']];
        if (! $found['result']) {
            return [$groups, $info];
        }

        foreach ($groups as $gi => $group) {
            $discount = 0.0;
            foreach ($group['_lines'] as $li => $line) {
                $part = (float) ($found['result']['lines'][$gi.':'.$li] ?? 0);
                $groups[$gi]['_lines'][$li]['discount_amount'] = $part;
                $discount += $part;
            }
            $discount = round($discount, 2);
            $groups[$gi]['discount_total'] = $discount;
            $groups[$gi]['total'] = round($group['total'] - $discount, 2);
            $groups[$gi]['seller_net'] = round($group['seller_net'] - $discount, 2);
        }

        $discount = $found['result']['discount'];

        return [$groups, [
            'code' => $found['promo']->code, 'applied' => true, 'discount' => $discount, 'error' => null,
            'message' => 'Code applied. You save '.number_format($discount, 2, '.', '').'.', '_promo' => $found['promo']->id,
        ]];
    }

    /**
     * The customer's convenience fee: a fixed amount per order or a % of all items, split over the seller shares in
     * proportion to their items (the last share takes the rounding), so each share is complete on its own: its cash on
     * delivery amount, its refund on a cancel, its invoice. Seller money (`seller_net`) is untouched.
     */
    private function addPlatformFee(array $groups): array
    {
        $value = max((float) get_settings('ecommerce_convenience_fee'), 0);
        $items = round((float) collect($groups)->sum('items_total'), 2);
        $fee = get_settings('ecommerce_convenience_fee_type') === 'percent'
            ? round($items * min($value, 100) / 100, 2)
            : round($value, 2);
        if ($fee <= 0 || $items <= 0) {
            return $groups;
        }

        $left = $fee;
        $last = array_key_last($groups);
        foreach ($groups as $i => $group) {
            $part = $i === $last ? $left : round($fee * $group['items_total'] / $items, 2);
            $left = round($left - $part, 2);
            $groups[$i]['platform_fee'] = $part;
            $groups[$i]['total'] = round($group['total'] + $part, 2);
        }

        return $groups;
    }

    private function sum(array $groups, string $key): float
    {
        return round((float) collect($groups)->sum($key), 2);
    }

    private function token(array $groups, array $totals): string
    {
        $basis = [
            array_map(fn ($g) => [
                $g['seller']['id'],
                array_map(fn ($i) => [$i['variant_id'], $i['quantity'], $i['unit_price']], $g['items']),
                $g['shipping_fee'], $g['handling_fee'], $g['platform_fee'], $g['discount_total'], $g['tax_total'], $g['total'], $g['shipping_error']['code'] ?? null, $g['minimum_order_error']['code'] ?? null,
            ], $groups),
            $totals,
        ];

        return hash('sha256', json_encode($basis));
    }
}
