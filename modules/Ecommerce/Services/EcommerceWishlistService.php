<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceWishlistItem;

/**
 * @group Ecommerce-Service-Wishlist
 *
 * Products a customer saved for later. Saving is idempotent and capped; what is LISTED is only what the customer could
 * buy here right now (the same visibility rule as browsing), but nothing is deleted when a product goes out of the
 * zone or the seller closes - it comes back with them. Moving to the cart needs no choice only for a product with one
 * active variant that is in stock; anything else is reported, never guessed.
 */
class EcommerceWishlistService
{
    public const MAX_ITEMS = 200;

    public const SKIP_NEEDS_CHOICE = 'needs_choice';

    public const SKIP_SOLD_OUT = 'sold_out';

    public const SKIP_UNAVAILABLE = 'unavailable';

    public const SKIP_REFUSED = 'refused';

    public function __construct(
        private readonly EcommerceDiscoveryService $discovery,
        private readonly EcommerceCartService $cart,
    ) {
    }

    /** Every saved product id, newest first (what the hearts on the cards need). @return list<int> */
    public function ids(User $user): array
    {
        return EcommerceWishlistItem::query()->where('user_id', $user->id)->orderByDesc('id')->pluck('ecommerce_product_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * The saved products the customer can see here, newest saved first, as browse rows.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, has_more: bool}
     */
    public function list(User $user, ?string $zoneId, int $page = 1, int $perPage = 20): array
    {
        $page = max($page, 1);
        $perPage = max(1, min($perPage, 50));
        $visible = $this->visibleIds($user, $zoneId);
        $slice = array_slice($visible, ($page - 1) * $perPage, $perPage);

        return [
            'items' => $this->discovery->rowsFor($zoneId, $slice),
            'total' => count($visible),
            'page' => $page,
            'per_page' => $perPage,
            'has_more' => count($visible) > $page * $perPage,
        ];
    }

    /** @throws ValidationException */
    public function add(User $user, int $productId): void
    {
        $product = EcommerceProduct::query()->where('status', EcommerceProduct::STATUS_ACTIVE)->find($productId);
        if (! $product) {
            throw ValidationException::withMessages(['product_id' => 'This product is not available.']);
        }

        DB::transaction(function () use ($user, $productId) {
            // Serialise a customer's own saves (double tap, two devices) so the cap cannot be beaten.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            if (EcommerceWishlistItem::query()->where('user_id', $user->id)->where('ecommerce_product_id', $productId)->exists()) {
                return;
            }
            if (EcommerceWishlistItem::query()->where('user_id', $user->id)->count() >= self::MAX_ITEMS) {
                throw ValidationException::withMessages(['product_id' => 'Your wishlist is full. Remove something first.']);
            }
            EcommerceWishlistItem::query()->create(['user_id' => $user->id, 'ecommerce_product_id' => $productId]);
        });
    }

    public function remove(User $user, int $productId): void
    {
        EcommerceWishlistItem::query()->where('user_id', $user->id)->where('ecommerce_product_id', $productId)->delete();
    }

    /**
     * Move saved products to the cart (1 each). [$productIds] null = every visible saved product. Moved ones leave the
     * wishlist; the rest stay, with the reason.
     *
     * @param  list<int>|null  $productIds
     * @return array{moved: list<int>, skipped: list<array{product_id: int, reason: string, message: ?string}>, cart: array<string, mixed>}
     */
    public function moveToCart(User $user, ?string $zoneId, ?array $productIds = null): array
    {
        $saved = $this->ids($user);
        $wanted = $productIds === null ? $saved : array_values(array_intersect($saved, array_map('intval', $productIds)));
        $visible = array_flip($this->visibleIds($user, $zoneId));

        $products = EcommerceProduct::query()->with(['variants' => fn ($q) => $q->where('is_active', true)])->whereIn('id', $wanted)->get()->keyBy('id');

        $moved = [];
        $skipped = [];
        foreach ($wanted as $id) {
            $product = $products->get($id);
            if (! $product || ! isset($visible[$id])) {
                $skipped[] = ['product_id' => $id, 'reason' => self::SKIP_UNAVAILABLE, 'message' => null];

                continue;
            }
            if ($product->variants->count() !== 1) {
                $skipped[] = ['product_id' => $id, 'reason' => self::SKIP_NEEDS_CHOICE, 'message' => null];

                continue;
            }
            $variant = $product->variants->first();
            if ($variant->available_qty <= 0) {
                $skipped[] = ['product_id' => $id, 'reason' => self::SKIP_SOLD_OUT, 'message' => null];

                continue;
            }
            try {
                $this->cart->addItem($user, $variant->id, 1, $zoneId);
                $moved[] = $id;
            } catch (ValidationException $e) {
                $skipped[] = ['product_id' => $id, 'reason' => self::SKIP_REFUSED, 'message' => collect($e->errors())->flatten()->first()];
            }
        }
        if ($moved !== []) {
            EcommerceWishlistItem::query()->where('user_id', $user->id)->whereIn('ecommerce_product_id', $moved)->delete();
        }

        return ['moved' => $moved, 'skipped' => $skipped, 'cart' => $this->cart->summary($user, $zoneId)];
    }

    /** Saved ids the customer can see here, newest saved first. @return list<int> */
    private function visibleIds(User $user, ?string $zoneId): array
    {
        $saved = $this->ids($user);
        if ($saved === []) {
            return [];
        }
        $visible = $this->discovery->visibleProducts($zoneId)->whereIn('ecommerce_products.id', $saved)->pluck('ecommerce_products.id')->map(fn ($v) => (int) $v)->flip();

        return array_values(array_filter($saved, fn ($id) => $visible->has($id)));
    }
}
