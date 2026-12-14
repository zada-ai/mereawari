<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Services\PharmacyCartService;
use Modules\Pharmacy\Services\PharmacyPromoCodeService;

/**
 * @group Pharmacy-Api-PromoCodes
 *
 * List and validate promo codes against the authenticated customer's current cart.
 */
class PromoCodeController extends Controller
{
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly PharmacyPromoCodeService $promoService,
        private readonly PharmacyCartService $cartService,
    ) {
    }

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

        $storeId = $summary['cart']->pharmacy_store_id;
        $subtotal = (float) ($summary['subtotal'] ?? 0);
        $cartLines = $this->buildCartLinesForPromo($summary['items']);

        $promos = $this->promoService->listForCart($user->id, $storeId, $subtotal, $cartLines);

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

        $storeId = $summary['cart']->pharmacy_store_id;
        $subtotal = (float) ($summary['subtotal'] ?? 0);
        $cartLines = $this->buildCartLinesForPromo($summary['items']);

        $result = $this->promoService->validate($validated['promo_code'], $user->id, $storeId, $subtotal, $cartLines);

        return $this->success([
            'promo_code' => strtoupper(trim($validated['promo_code'])),
            'discount_amount' => $result['discount_amount'],
            'message' => $result['message'],
        ]);
    }

    /**
     * @param  iterable<\Modules\Pharmacy\Models\PharmacyCartItem>  $items
     * @return array<int, array{product_id: int, category_id: int|null, line_total: float}>
     */
    private function buildCartLinesForPromo(iterable $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $lines[] = [
                'product_id' => $item->product->id,
                'category_id' => $item->product->pharmacy_category_id,
                'line_total' => (float) $item->line_total,
            ];
        }

        return $lines;
    }
}
