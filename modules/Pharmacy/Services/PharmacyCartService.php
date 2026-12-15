<?php

namespace Modules\Pharmacy\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\Models\PharmacyCart;
use Modules\Pharmacy\Models\PharmacyCartItem;
use Modules\Pharmacy\Models\PharmacyProduct;

/**
 * @group Pharmacy-Service-Cart
 *
 * Customer cart CRUD and priced summaries for the API.
 */
class PharmacyCartService
{
    public function __construct(private readonly PharmacyPricingService $pricing)
    {
    }

    /**
     * @return array{cart: ?PharmacyCart, items: Collection<int, PharmacyCartItem>, subtotal: float, item_count: int}
     */
    public function getCartSummary(User $user): array
    {
        $cart = PharmacyCart::query()->where('user_id', $user->id)->first();

        if (! $cart) {
            return ['cart' => null, 'items' => collect(), 'subtotal' => 0.0, 'item_count' => 0];
        }

        $cart->load(['store', 'items.product']);

        $pricedItems = $cart->items->map(fn (PharmacyCartItem $line) => $this->decorateLine($line));

        return [
            'cart' => $cart,
            'items' => $pricedItems,
            'subtotal' => round($pricedItems->sum(fn ($line) => $line->line_total), 2),
            'item_count' => (int) $pricedItems->sum('quantity'),
        ];
    }

    /**
     * @param  array{pharmacy_product_id: int, quantity?: int}  $payload
     */
    public function addItem(User $user, array $payload): array
    {
        $product = PharmacyProduct::query()
            ->where('id', $payload['pharmacy_product_id'])
            ->where('active', true)
            ->where('is_available', true)
            ->firstOrFail();

        $quantity = max(1, (int) ($payload['quantity'] ?? 1));

        return DB::transaction(function () use ($user, $product, $quantity) {
            $cart = PharmacyCart::query()->where('user_id', $user->id)->first();

            if ($cart && (int) $cart->pharmacy_store_id !== (int) $product->pharmacy_store_id) {
                throw ValidationException::withMessages([
                    'cart' => 'Your cart has items from another store. Clear the cart to continue.',
                ]);
            }

            if (! $cart) {
                $cart = PharmacyCart::create(['user_id' => $user->id, 'pharmacy_store_id' => $product->pharmacy_store_id]);
            }

            $existing = $cart->items()->where('pharmacy_product_id', $product->id)->first();

            if ($existing) {
                $existing->update(['quantity' => $existing->quantity + $quantity]);
            } else {
                $cart->items()->create(['pharmacy_product_id' => $product->id, 'quantity' => $quantity]);
            }

            return $this->getCartSummary($user);
        });
    }

    public function updateItemQuantity(User $user, int $cartItemId, int $quantity): array
    {
        if ($quantity < 1) {
            return $this->removeItem($user, $cartItemId);
        }

        $line = $this->findUserCartItem($user, $cartItemId);
        $line->update(['quantity' => $quantity]);

        return $this->getCartSummary($user);
    }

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

    public function clearCart(User $user): array
    {
        $cart = PharmacyCart::query()->where('user_id', $user->id)->first();

        if ($cart) {
            $cart->items()->delete();
            $cart->delete();
        }

        return $this->getCartSummary($user);
    }

    private function findUserCartItem(User $user, int $cartItemId): PharmacyCartItem
    {
        return PharmacyCartItem::query()
            ->where('id', $cartItemId)
            ->whereHas('cart', fn ($query) => $query->where('user_id', $user->id))
            ->firstOrFail();
    }

    private function decorateLine(PharmacyCartItem $line): PharmacyCartItem
    {
        $product = $line->product;
        $unitPrice = $this->pricing->unitPrice($product);

        $line->setAttribute('name', $product->name);
        $line->setAttribute('image_url', $product->image_url);
        $line->setAttribute('unit_of_measure', $product->unit_of_measure);
        $line->setAttribute('unit_price', $unitPrice);
        // The shelf price, so the app can say how much the discounts save.
        $line->setAttribute('list_price', (float) $product->price);
        $line->setAttribute('line_total', round($unitPrice * $line->quantity, 2));
        $line->setAttribute('in_stock', $product->in_stock);
        $line->setAttribute('requires_prescription', (bool) $product->requires_prescription);

        return $line;
    }
}
