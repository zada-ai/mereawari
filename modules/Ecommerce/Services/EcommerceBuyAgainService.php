<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceProductVariant;

/**
 * @group Ecommerce-Service-BuyAgain
 *
 * "Buy it again": puts the items of a past order (or of one package of it) back in the customer's cart at today's price.
 * Whatever cannot be bought now (sold out, no longer sold, seller closed or not serving this location) is left out and
 * named with the reason; an item with less stock than before is added with what is left. Nothing here places an order.
 */
class EcommerceBuyAgainService
{
    public function __construct(private readonly EcommerceCartService $cart)
    {
    }

    /**
     * @return array{added: list<array{name: string, quantity: int, requested: int}>, skipped: list<array{name: string, reason: string}>}
     */
    public function run(User $user, EcommerceOrder $order, ?int $subOrderId, ?string $zoneId): array
    {
        $order->loadMissing('subOrders.items');
        $subs = $subOrderId === null ? $order->subOrders : $order->subOrders->where('id', $subOrderId);
        $added = [];
        $skipped = [];

        foreach ($subs as $sub) {
            foreach ($sub->items as $item) {
                $name = $item->product_name.($item->variant_label ? ' ('.$item->variant_label.')' : '');
                $variantId = (int) $item->ecommerce_product_variant_id;
                $variant = $variantId ? EcommerceProductVariant::query()->find($variantId) : null;
                if (! $variant) {
                    $skipped[] = ['name' => $name, 'reason' => 'No longer sold.'];

                    continue;
                }

                $quantity = (int) $item->quantity;
                try {
                    $this->cart->addItem($user, $variantId, $quantity, $zoneId);
                    $added[] = ['name' => $name, 'quantity' => $quantity, 'requested' => $quantity];
                } catch (ValidationException $e) {
                    $left = (int) $variant->fresh()->available_qty;
                    if ($left > 0 && $left < $quantity && $this->tryLess($user, $variantId, $left, $zoneId)) {
                        $added[] = ['name' => $name, 'quantity' => $left, 'requested' => $quantity];

                        continue;
                    }
                    $skipped[] = ['name' => $name, 'reason' => (string) collect($e->errors())->flatten()->first()];
                }
            }
        }

        return ['added' => $added, 'skipped' => $skipped];
    }

    private function tryLess(User $user, int $variantId, int $quantity, ?string $zoneId): bool
    {
        try {
            $this->cart->addItem($user, $variantId, $quantity, $zoneId);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }
}
