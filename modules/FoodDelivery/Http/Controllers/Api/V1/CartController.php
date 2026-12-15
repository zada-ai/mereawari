<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\FoodCartService;
use Modules\FoodDelivery\Services\LocationSessionService;
use Modules\FoodDelivery\Transformers\FoodCartTransformer;

/**
 * @group Food-Api-Cart
 *
 * Authenticated customer cart: view, add, update, remove, and clear items.
 */
class CartController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * CartController constructor.
     *
     * @param FoodCartService $cartService
     * @param FoodCartTransformer $cartTransformer
     * @param LocationSessionService $location
     */
    public function __construct(
        private readonly FoodCartService $cartService,
        private readonly FoodCartTransformer $cartTransformer,
        private readonly LocationSessionService $location
    ) {}

    /**
     * Return the current cart summary for the authenticated user.
     */
    public function show(Request $request): JsonResponse
    {
        $summary = $this->cartService->getCartSummary($request->user());
        $deliveryLocation = $this->location->resolve($request);

        return $this->success($this->cartTransformer->transform($summary, $deliveryLocation));
    }

    /**
     * Add a menu item (with optional variants/addons) to the cart.
     *
     * @bodyParam food_menu_item_id integer required Menu item id.
     * @bodyParam quantity integer optional Quantity (1-99). Example: 1
     * @bodyParam variant_option_ids integer[] optional Selected variant option ids.
     * @bodyParam addons object[] optional Addon lines with id and optional qty.
     * @bodyParam addons[].id integer required Addon id when addons are sent.
     * @bodyParam addons[].qty integer optional Addon quantity (1-20).
     */
    public function storeItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'food_menu_item_id' => ['required', 'integer', 'exists:food_menu_items,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
            'variant_option_ids' => ['nullable', 'array'],
            'variant_option_ids.*' => ['integer'],
            'addons' => ['nullable', 'array'],
            'addons.*.id' => ['required_with:addons', 'integer'],
            'addons.*.qty' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $summary = $this->cartService->addItem($request->user(), $validated);
        $deliveryLocation = $this->location->resolve($request);

        return $this->success($this->cartTransformer->transform($summary, $deliveryLocation), [], 201);
    }

    /**
     * Update quantity for a cart line item.
     *
     * @urlParam id integer required Cart item id.
     * @bodyParam quantity integer required New quantity (1-99). Example: 2
     */
    public function updateItem(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $summary = $this->cartService->updateItemQuantity(
            $request->user(),
            $id,
            (int) $validated['quantity']
        );
        $deliveryLocation = $this->location->resolve($request);

        return $this->success($this->cartTransformer->transform($summary, $deliveryLocation));
    }

    /**
     * Remove a line item from the cart.
     *
     * @urlParam id integer required Cart item id.
     */
    public function destroyItem(Request $request, int $id): JsonResponse
    {
        $summary = $this->cartService->removeItem($request->user(), $id);
        $deliveryLocation = $this->location->resolve($request);

        return $this->success($this->cartTransformer->transform($summary, $deliveryLocation));
    }

    /**
     * Clear all items from the authenticated user's cart.
     */
    public function clear(Request $request): JsonResponse
    {
        $summary = $this->cartService->clearCart($request->user());
        $deliveryLocation = $this->location->resolve($request);

        return $this->success($this->cartTransformer->transform($summary, $deliveryLocation));
    }
}
