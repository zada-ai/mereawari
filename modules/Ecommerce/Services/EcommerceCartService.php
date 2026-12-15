<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\EcommerceCart;
use Modules\Ecommerce\Models\EcommerceCartItem;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;

/**
 * @group Ecommerce-Service-Cart
 *
 * One cart per customer holding lines from many sellers. The cart never silently drops or edits a
 * line: when stock, price or the seller's availability changes it reports the problem on the line
 * so the customer decides, and checkout (later) re-validates everything server-side.
 */
class EcommerceCartService
{
    public const MAX_LINES = 50;

    public const MAX_QUANTITY = 99;

    public const LINE_OK = 'ok';

    public const LINE_OUT_OF_STOCK = 'out_of_stock';

    public const LINE_INSUFFICIENT_STOCK = 'insufficient_stock';

    public const LINE_UNAVAILABLE = 'unavailable';

    public const LINE_SELLER_CLOSED = 'seller_closed';

    public const LINE_SELLER_UNAVAILABLE = 'seller_unavailable';

    /**
     * Add a variant (or raise its quantity). The customer's zone must be the seller's zone.
     *
     * @return array<string, mixed> the updated cart summary
     *
     * @throws ValidationException
     */
    public function addItem(User $user, int $variantId, int $quantity, ?string $zoneId): array
    {
        $quantity = max(1, min($quantity, self::MAX_QUANTITY));

        DB::transaction(function () use ($user, $variantId, $quantity, $zoneId) {
            $cart = EcommerceCart::query()->firstOrCreate(['user_id' => $user->id]);
            // Serialise concurrent adds for one customer (double tap, two devices).
            EcommerceCart::query()->whereKey($cart->id)->lockForUpdate()->first();

            $variant = EcommerceProductVariant::query()->with(['product', 'product.store'])->find($variantId);
            $this->assertSellable($variant, $zoneId);

            $line = $cart->items()->where('ecommerce_product_variant_id', $variant->id)->first();

            if (! $line && $cart->items()->count() >= self::MAX_LINES) {
                throw ValidationException::withMessages(['cart' => 'Your cart is full. Remove something first.']);
            }

            $wanted = min(($line?->quantity ?? 0) + $quantity, self::MAX_QUANTITY);
            $available = $variant->available_qty;
            if ($wanted > $available) {
                throw ValidationException::withMessages([
                    'quantity' => $available > 0
                        ? "Only {$available} left in stock."
                        : 'This item is out of stock.',
                ]);
            }

            if ($line) {
                $line->update(['quantity' => $wanted, 'unit_price_snapshot' => $variant->price]);
            } else {
                $cart->items()->create([
                    'ecommerce_product_variant_id' => $variant->id,
                    'ecommerce_store_id' => $variant->ecommerce_store_id,
                    'quantity' => $wanted,
                    'unit_price_snapshot' => $variant->price,
                ]);
            }
        });

        return $this->summary($user, $zoneId);
    }

    /** Set a line's quantity. Raising it past the available stock is refused. */
    public function setQuantity(User $user, int $itemId, int $quantity, ?string $zoneId): array
    {
        $quantity = max(1, min($quantity, self::MAX_QUANTITY));

        DB::transaction(function () use ($user, $itemId, $quantity) {
            $line = $this->ownLine($user, $itemId, lock: true);
            $variant = EcommerceProductVariant::query()->find($line->ecommerce_product_variant_id);

            if (! $variant || ! $variant->is_active) {
                throw ValidationException::withMessages(['item' => 'This item is no longer available. Remove it from your cart.']);
            }
            if ($quantity > $variant->available_qty) {
                $available = $variant->available_qty;
                throw ValidationException::withMessages([
                    'quantity' => $available > 0 ? "Only {$available} left in stock." : 'This item is out of stock.',
                ]);
            }

            $line->update(['quantity' => $quantity, 'unit_price_snapshot' => $variant->price]);
        });

        return $this->summary($user, $zoneId);
    }

    public function remove(User $user, int $itemId, ?string $zoneId): array
    {
        $this->ownLine($user, $itemId)->delete();

        return $this->summary($user, $zoneId);
    }

    public function clear(User $user, ?string $zoneId): array
    {
        $cart = EcommerceCart::query()->where('user_id', $user->id)->first();
        $cart?->items()->delete();
        $cart?->update(['promo_code' => null]);

        return $this->summary($user, $zoneId);
    }

    /** The customer accepts today's prices: snapshots are reset so "price changed" warnings clear. */
    public function refreshPrices(User $user, ?string $zoneId): array
    {
        $cart = EcommerceCart::query()->where('user_id', $user->id)->first();
        $cart?->items()->with('variant')->get()->each(function (EcommerceCartItem $line) {
            if ($line->variant && ! $line->variant->trashed()) {
                $line->update(['unit_price_snapshot' => $line->variant->price]);
            }
        });

        return $this->summary($user, $zoneId);
    }

    /**
     * The cart grouped by seller, every line judged against the live catalog.
     *
     * @return array{
     *   groups: list<array<string, mixed>>, item_count: int, line_count: int,
     *   items_total: float, payable_items_total: float, has_issues: bool, checkout_ready: bool
     * }
     */
    public function summary(User $user, ?string $zoneId): array
    {
        $cart = EcommerceCart::query()->where('user_id', $user->id)->first();
        $lines = $cart
            ? $cart->items()->with([
                'variant.optionValues',
                'variant.product' => fn ($q) => $q->withTrashed(),
                'variant.product.images',
                'store',
            ])->get()
            : collect();

        $groups = [];
        foreach ($lines as $line) {
            $row = $this->presentLine($line, $zoneId);
            $storeId = $line->ecommerce_store_id;
            $groups[$storeId] ??= [
                'seller' => [
                    'id' => $storeId,
                    'name' => $line->store?->name,
                    'logo_url' => $line->store?->logo_url,
                    'city' => $line->store?->city,
                    'free_shipping_threshold' => $line->store?->free_shipping_threshold !== null && (float) $line->store->free_shipping_threshold > 0 ? (float) $line->store->free_shipping_threshold : null,
                ],
                'items' => [],
                'items_total' => 0.0,
                'payable_items_total' => 0.0,
                'has_issues' => false,
            ];
            $groups[$storeId]['items'][] = $row;
            $groups[$storeId]['items_total'] = round($groups[$storeId]['items_total'] + $row['line_total'], 2);
            if ($row['status'] === self::LINE_OK) {
                $groups[$storeId]['payable_items_total'] = round($groups[$storeId]['payable_items_total'] + $row['line_total'], 2);
            } else {
                $groups[$storeId]['has_issues'] = true;
            }
        }
        $groups = array_values($groups);

        $hasIssues = collect($groups)->contains('has_issues', true);
        $payable = round((float) collect($groups)->sum('payable_items_total'), 2);

        return [
            'groups' => $groups,
            'item_count' => (int) $lines->sum('quantity'),
            'line_count' => $lines->count(),
            'items_total' => round((float) collect($groups)->sum('items_total'), 2),
            'payable_items_total' => round((float) collect($groups)->sum('payable_items_total'), 2),
            'has_issues' => $hasIssues,
            'checkout_ready' => $lines->isNotEmpty() && ! $hasIssues,
            'promo_code' => $lines->isNotEmpty() ? ($cart?->promo_code) : null,
            'savings' => $this->savings($groups),
            'free_delivery' => $this->freeDelivery($groups),
        ];
    }

    /**
     * What the customer saves against the listed prices (MRP): "Bag Total (MRP)", "Store Discount" and the total saved.
     * Only lines that can be ordered count, as with the payable total.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return array{mrp_total: float, discount_total: float}
     */
    private function savings(array $groups): array
    {
        $mrp = 0.0;
        $pay = 0.0;
        foreach ($groups as $group) {
            foreach ($group['items'] as $row) {
                if ($row['status'] !== self::LINE_OK) {
                    continue;
                }
                $mrp += max((float) ($row['compare_at_price'] ?? 0), (float) $row['unit_price']) * $row['quantity'];
                $pay += $row['line_total'];
            }
        }

        return ['mrp_total' => round($mrp, 2), 'discount_total' => round(max($mrp - $pay, 0), 2)];
    }

    /**
     * The "Add X more for free delivery" banner. Delivery is charged per seller, so this follows the seller that is
     * closest to its threshold (and says which); when every seller with a threshold has reached it, `reached` is true.
     * Null when no seller in the cart offers free delivery.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return array<string, mixed>|null
     */
    private function freeDelivery(array $groups): ?array
    {
        $best = null;
        $allReached = true;
        $withThreshold = 0;
        foreach ($groups as $group) {
            $threshold = $group['seller']['free_shipping_threshold'] ?? null;
            if ($threshold === null || $group['payable_items_total'] <= 0) {
                continue;
            }
            $withThreshold++;
            $remaining = round($threshold - $group['payable_items_total'], 2);
            if ($remaining > 0) {
                $allReached = false;
                if ($best === null || $remaining < $best['remaining']) {
                    $best = [
                        'seller_id' => $group['seller']['id'],
                        'seller_name' => $group['seller']['name'],
                        'threshold' => $threshold,
                        'remaining' => $remaining,
                        'progress' => round(min($group['payable_items_total'] / $threshold, 1), 4),
                        'reached' => false,
                    ];
                }
            } elseif ($best === null) {
                $last = [
                    'seller_id' => $group['seller']['id'],
                    'seller_name' => $group['seller']['name'],
                    'threshold' => $threshold,
                    'remaining' => 0.0,
                    'progress' => 1.0,
                    'reached' => true,
                ];
            }
        }
        if ($withThreshold === 0) {
            return null;
        }

        return $allReached ? ($last ?? null) : $best;
    }

    // ------------------------------------------------------------ internals

    /** @return array<string, mixed> */
    private function presentLine(EcommerceCartItem $line, ?string $zoneId): array
    {
        $variant = $line->variant;
        $product = $variant?->product;
        $store = $line->store;

        $status = $this->lineStatus($line, $variant, $product, $store, $zoneId);
        $current = $variant && ! $variant->trashed() ? (float) $variant->price : (float) $line->unit_price_snapshot;
        $available = $variant && ! $variant->trashed() ? $variant->available_qty : 0;

        $image = $product?->images->firstWhere('ecommerce_product_variant_id', $variant?->id)?->url ?? $product?->image_url;

        return [
            'id' => $line->id,
            'variant_id' => $line->ecommerce_product_variant_id,
            'product_id' => $product?->id,
            'name' => $product?->name,
            'label' => $variant ? $variant->optionLabel() : '',
            'sku' => $variant?->sku,
            'image_url' => $image,
            'quantity' => $line->quantity,
            'unit_price' => $current,
            'compare_at_price' => $variant && $variant->compare_at_price !== null && (float) $variant->compare_at_price > $current ? (float) $variant->compare_at_price : null,
            'discount_percent' => $variant && $variant->compare_at_price !== null && (float) $variant->compare_at_price > $current ? (int) round(((float) $variant->compare_at_price - $current) / (float) $variant->compare_at_price * 100) : 0,
            'price_snapshot' => (float) $line->unit_price_snapshot,
            'price_changed' => abs($current - (float) $line->unit_price_snapshot) > 0.004,
            'line_total' => round($current * $line->quantity, 2),
            'available_qty' => $available,
            'status' => $status,
        ];
    }

    private function lineStatus(EcommerceCartItem $line, ?EcommerceProductVariant $variant, ?EcommerceProduct $product, $store, ?string $zoneId): string
    {
        if (! $variant || $variant->trashed() || ! $variant->is_active || ! $product || $product->trashed() || $product->status !== EcommerceProduct::STATUS_ACTIVE) {
            return self::LINE_UNAVAILABLE;
        }
        if (! $store || ! $store->approve || ! $store->active) {
            return self::LINE_SELLER_UNAVAILABLE;
        }
        if ($zoneId === null || (string) $store->zone_id !== (string) $zoneId) {
            return self::LINE_SELLER_UNAVAILABLE;
        }
        if (! $store->is_open) {
            return self::LINE_SELLER_CLOSED;
        }
        $available = $variant->available_qty;
        if ($available <= 0) {
            return self::LINE_OUT_OF_STOCK;
        }
        if ($line->quantity > $available) {
            return self::LINE_INSUFFICIENT_STOCK;
        }

        return self::LINE_OK;
    }

    /** @throws ValidationException */
    private function assertSellable(?EcommerceProductVariant $variant, ?string $zoneId): void
    {
        $product = $variant?->product;
        $store = $product?->store;

        if (! $variant || ! $variant->is_active || ! $product || $product->status !== EcommerceProduct::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['variant_id' => 'This item is not available.']);
        }
        if (! $store || ! $store->approve || ! $store->active) {
            throw ValidationException::withMessages(['variant_id' => 'This seller is not available.']);
        }
        if ($zoneId === null || (string) $store->zone_id !== (string) $zoneId) {
            throw ValidationException::withMessages(['variant_id' => 'This seller does not deliver to your location.']);
        }
        if (! $store->is_open) {
            throw ValidationException::withMessages(['variant_id' => 'This seller is not taking orders right now.']);
        }
    }

    private function ownLine(User $user, int $itemId, bool $lock = false): EcommerceCartItem
    {
        $query = EcommerceCartItem::query()
            ->whereKey($itemId)
            ->whereHas('cart', fn ($q) => $q->where('user_id', $user->id));

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }
}
