<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\FoodCartService;
use Modules\FoodDelivery\Services\FoodPromoCodeService;

/**
 * @group Food-Api-PromoCodes
 *
 * List and validate promo codes against the authenticated customer's current cart.
 */
class PromoCodeController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * PromoCodeController constructor.
     *
     * @param FoodPromoCodeService $promoService
     * @param FoodCartService $cartService
     */
    public function __construct(
        private readonly FoodPromoCodeService $promoService,
        private readonly FoodCartService $cartService,
    ) {}

    /**
     * List available promo codes for the current cart (eligible + ineligible).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $summary = $this->cartService->getCartSummary($user);

        if (! $summary['cart'] || $summary['items']->isEmpty()) {
            return $this->success(['promos' => []]);
        }

        $storeId = $summary['cart']->food_store_id;
        $subtotal = (float) ($summary['subtotal'] ?? collect($summary['items'])->sum('line_total'));

        $cartLines = $summary['items']->map(fn ($item) => [
            'menu_item_id' => (int) $item->food_menu_item_id,
            'category_id' => (int) ($item->menuItem->food_menu_category_id ?? 0),
            'line_total' => (float) $item->line_total,
        ])->values()->all();

        $promos = $this->promoService->listForCart(
            $user->id,
            $storeId,
            $subtotal,
            $cartLines
        );

        return $this->success(['promos' => $promos]);
    }

    /**
     * Validate a promo code against the current cart and return the discount.
     *
     * @bodyParam promo_code string required Promo code to validate. Max 50 chars. Example: SAVE10
     */
    public function apply(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'promo_code' => ['required', 'string', 'max:50'],
        ]);

        $user = $request->user();
        $summary = $this->cartService->getCartSummary($user);

        if (! $summary['cart'] || $summary['items']->isEmpty()) {
            return response()->json([
                'message' => 'Your cart is empty.',
            ], 422);
        }

        $storeId  = $summary['cart']->food_store_id;
        $subtotal = (float) ($summary['subtotal'] ?? collect($summary['items'])->sum('line_total'));

        // Build cart lines for item-scope validation.
        $cartLines = $summary['items']->map(fn ($item) => [
            'menu_item_id' => (int) $item->food_menu_item_id,
            'category_id'  => (int) ($item->menuItem->food_menu_category_id ?? 0),
            'line_total'   => (float) $item->line_total,
        ])->values()->all();

        $result = $this->promoService->validate(
            $validated['promo_code'],
            $user->id,
            $storeId,
            $subtotal,
            $cartLines
        );

        return $this->success([
            'promo_code'      => strtoupper(trim($validated['promo_code'])),
            'discount_amount' => $result['discount_amount'],
            'message'         => $result['message'],
        ]);
    }
}
