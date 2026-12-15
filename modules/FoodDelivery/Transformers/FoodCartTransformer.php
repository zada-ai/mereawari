<?php

namespace Modules\FoodDelivery\Transformers;

use Illuminate\Support\Collection;
use Modules\FoodDelivery\Models\FoodCart;
use Modules\FoodDelivery\Models\FoodCartItem;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Services\FoodCheckoutQuoteService;

/**
 * @group Food-Transformer-Cart
 *
 * Builds cart summary payload (store, lines, subtotal) for the customer food API checkout flow.
 */
class FoodCartTransformer
{
    /**
     * FoodCartTransformer constructor.
     *
     * @param  FoodCheckoutQuoteService  $quoteService
     */
    public function __construct(
        private readonly FoodCheckoutQuoteService $quoteService
    ) {}

    /**
     * Transform a cart summary into the API cart response shape.
     *
     * @param  array{cart: ?FoodCart, items: Collection, subtotal: float, item_count: int}  $summary
     * @param  array{lat?: float, lng?: float, address?: ?string}|null  $deliveryLocation
     * @return array<string, mixed>
     */
    public function transform(array $summary, ?array $deliveryLocation = null): array
    {
        /** @var FoodCart|null $cart */
        $cart = $summary['cart'];

        return [
            'store' => $cart?->store
                ? $this->transformStore($cart->store, $deliveryLocation)
                : null,
            'items' => $summary['items']->map(fn (FoodCartItem $line) => [
                'id' => $line->id,
                'food_menu_item_id' => $line->food_menu_item_id,
                'name' => $line->name,
                'image_url' => $line->image_url,
                'food_type' => $line->food_type,
                'quantity' => (int) $line->quantity,
                'unit_price' => (float) $line->unit_price,
                'line_total' => (float) $line->line_total,
                'variant_labels' => $line->variant_labels ?? [],
                'addon_labels' => $line->addon_labels ?? [],
                'variations' => $line->variations,
            ])->values()->all(),
            'subtotal' => (float) $summary['subtotal'],
            'item_count' => (int) $summary['item_count'],
            'min_order_value' => $cart?->store
                ? (float) $cart->store->resolvedMinimumOrderValue()
                : 0.0,
        ];
    }

    /**
     * Delegate store slice of the cart payload (fees / delivery quote).
     *
     * @param  FoodStore  $store
     * @param  array{lat?: float, lng?: float, address?: ?string}|null  $deliveryLocation
     * @return array<string, mixed>
     */
    private function transformStore(FoodStore $store, ?array $deliveryLocation): array
    {
        return $this->quoteService->transformStore($store, $deliveryLocation);
    }
}
