<?php

namespace Modules\FoodDelivery\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\FoodDelivery\Models\FoodCart;
use Modules\FoodDelivery\Models\FoodCartItem;
use Modules\FoodDelivery\Models\MenuItem;

/**
 * @group Food-Service-Cart
 *
 * Customer cart CRUD and priced summaries for API / user-web checkout.
 */
class FoodCartService
{
    /**
     * FoodCartService constructor.
     *
     * @param MenuPricingService $pricing
     */
    public function __construct(private readonly MenuPricingService $pricing)
    {
    }

    /**
     * Load the user's cart with priced line totals for API/checkout.
     *
     * @return array{cart: FoodCart, items: Collection<int, FoodCartItem>, subtotal: float, item_count: int}
     */
    public function getCartSummary(User $user): array
    {
        $cart = $this->getOrEmptyCart($user);

        if (! $cart) {
            return [
                'cart' => null,
                'items' => collect(),
                'subtotal' => 0.0,
                'item_count' => 0,
            ];
        }

        $cart->load([
            'store',
            'items.menuItem.variantGroups.options',
            'items.menuItem.addons',
        ]);

        $pricedItems = $cart->items->map(fn (FoodCartItem $line) => $this->decorateLine($line));

        return [
            'cart' => $cart,
            'items' => $pricedItems,
            'subtotal' => round($pricedItems->sum(fn ($line) => $line->line_total), 2),
            'item_count' => (int) $pricedItems->sum('quantity'),
        ];
    }

    /**
     * Add a menu item (or merge quantity) into the user's single-store cart.
     *
     * @param  array{
     *   food_menu_item_id: int,
     *   quantity?: int,
     *   variant_option_ids?: array<int>,
     *   addons?: array<int, array{id: int, qty: int}>
     * }  $payload
     */
    public function addItem(User $user, array $payload): array
    {
        $menuItem = MenuItem::query()
            ->where('id', $payload['food_menu_item_id'])
            ->where('active', true)
            ->where('is_available', true)
            ->with(['variantGroups.options', 'addons', 'store'])
            ->firstOrFail();

        $quantity = max(1, (int) ($payload['quantity'] ?? 1));
        $variations = $this->pricing->buildVariations($menuItem, $payload);

        return DB::transaction(function () use ($user, $menuItem, $quantity, $variations) {
            $cart = FoodCart::query()->where('user_id', $user->id)->first();

            if ($cart && (int) $cart->food_store_id !== (int) $menuItem->food_store_id) {
                throw ValidationException::withMessages([
                    'cart' => 'Your cart has items from another restaurant. Clear the cart to continue.',
                ]);
            }

            if (! $cart) {
                $cart = FoodCart::create([
                    'user_id' => $user->id,
                    'food_store_id' => $menuItem->food_store_id,
                ]);
            }

            $existing = $cart->items()
                ->where('food_menu_item_id', $menuItem->id)
                ->get()
                ->first(fn (FoodCartItem $line) => $this->pricing->variationsMatch($line->variations ?? [], $variations));

            if ($existing) {
                $existing->update(['quantity' => $existing->quantity + $quantity]);
            } else {
                $cart->items()->create([
                    'food_menu_item_id' => $menuItem->id,
                    'quantity' => $quantity,
                    'variations' => $variations,
                ]);
            }

            return $this->getCartSummary($user);
        });
    }

    /**
     * Update a cart line quantity; quantity below 1 removes the line.
     *
     * @return array{cart: FoodCart, items: Collection<int, FoodCartItem>, subtotal: float, item_count: int}
     */
    public function updateItemQuantity(User $user, int $cartItemId, int $quantity): array
    {
        if ($quantity < 1) {
            return $this->removeItem($user, $cartItemId);
        }

        $line = $this->findUserCartItem($user, $cartItemId);
        $line->update(['quantity' => $quantity]);

        return $this->getCartSummary($user);
    }

    /**
     * Remove one cart line and delete the cart when empty.
     *
     * @return array{cart: FoodCart, items: Collection<int, FoodCartItem>, subtotal: float, item_count: int}
     */
    public function removeItem(User $user, int $cartItemId): array
    {
        $line = $this->findUserCartItem($user, $cartItemId);
        $cart = $line->cart;
        $line->delete();

        if ($cart && $cart->items()->count() === 0) {
            $cart->delete();
        }

        return $this->getCartSummary($user);
    }

    /**
     * Clear all cart items and the cart row for the user.
     *
     * @return array{cart: FoodCart, items: Collection<int, FoodCartItem>, subtotal: float, item_count: int}
     */
    public function clearCart(User $user): array
    {
        $cart = FoodCart::query()->where('user_id', $user->id)->first();

        if ($cart) {
            $cart->items()->delete();
            $cart->delete();
        }

        return $this->getCartSummary($user);
    }

    /**
     * Unit price for a menu item with selected variants/addons.
     *
     * @param  array{variant_option_ids?: array<int>, addons?: array<int, array{id: int, qty: int}>}  $variations
     */
    public function calculateUnitPrice(MenuItem $menuItem, array $variations): float
    {
        return $this->pricing->calculateUnitPrice($menuItem, $variations);
    }

    private function getOrEmptyCart(User $user): ?FoodCart
    {
        return FoodCart::query()->where('user_id', $user->id)->first();
    }

    /** Resolve a cart line owned by the given user or fail. */
    private function findUserCartItem(User $user, int $cartItemId): FoodCartItem
    {
        return FoodCartItem::query()
            ->where('id', $cartItemId)
            ->whereHas('cart', fn ($query) => $query->where('user_id', $user->id))
            ->firstOrFail();
    }

    /** Attach display/pricing attributes onto a cart line for API responses. */
    private function decorateLine(FoodCartItem $line): FoodCartItem
    {
        $menuItem = $line->menuItem;
        $variations = $line->variations ?? [];
        $unitPrice = $this->pricing->calculateUnitPrice($menuItem, $variations);

        $line->setAttribute('name', $menuItem->name);
        $line->setAttribute('image_url', $menuItem->image_url);
        $line->setAttribute('food_type', $menuItem->food_type);
        $line->setAttribute('unit_price', $unitPrice);
        $line->setAttribute('line_total', round($unitPrice * $line->quantity, 2));
        $line->setAttribute('variant_labels', $this->pricing->variantLabels($menuItem, $variations));
        $line->setAttribute('addon_labels', $this->pricing->addonLabels($menuItem, $variations));

        return $line;
    }
}
