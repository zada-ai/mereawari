<?php

namespace Modules\Grocery\Transformers;

use Modules\Grocery\Models\GroceryCartItem;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Services\GroceryCheckoutQuoteService;

/**
 * @group Grocery-Transformer-Cart
 *
 * Builds cart summary payload (store, lines, subtotal) for the customer API checkout flow.
 */
class GroceryCartTransformer
{
    public function __construct(private readonly GroceryCheckoutQuoteService $quoteService)
    {
    }

    /**
     * @param  array{cart: ?\Modules\Grocery\Models\GroceryCart, items: \Illuminate\Support\Collection, subtotal: float, item_count: int}  $summary
     * @param  array{lat?: float, lng?: float, address?: ?string}|null  $deliveryLocation
     * @return array<string, mixed>
     */
    public function transform(array $summary, ?array $deliveryLocation = null): array
    {
        $cart = $summary['cart'];

        return [
            'store' => $cart?->store ? $this->quoteService->transformStore($cart->store, $deliveryLocation) : null,
            'items' => $summary['items']->map(fn (GroceryCartItem $line) => [
                'id' => $line->id,
                'grocery_product_id' => $line->grocery_product_id,
                'name' => $line->name,
                'image_url' => $line->image_url,
                'unit_of_measure' => $line->unit_of_measure,
                'quantity' => (int) $line->quantity,
                'unit_price' => (float) $line->unit_price,
                'list_price' => (float) ($line->list_price ?? $line->unit_price),
                'line_total' => (float) $line->line_total,
                'in_stock' => (bool) $line->in_stock,
            ])->values()->all(),
            'subtotal' => (float) $summary['subtotal'],
            'item_count' => (int) $summary['item_count'],
            // What the discounts take off the shelf prices, for the "Saved" on the cart bar.
            'saved_total' => round($summary['items']->sum(fn ($line) => max(0.0, (float) ($line->list_price ?? $line->unit_price) - (float) $line->unit_price) * (int) $line->quantity), 2),
            'min_order_value' => $cart?->store ? (float) $cart->store->resolvedMinimumOrderValue() : 0.0,
        ];
    }
}
