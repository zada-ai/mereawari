<?php

namespace Modules\Grocery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Grocery\Enums\GroceryPosPaymentMethod;
use Modules\Grocery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Services\GroceryOrderService;
use Modules\Grocery\Services\GroceryPosService;
use Modules\Grocery\Services\StorePortalContext;

/**
 * @group Grocery-Api-Store-Pos
 *
 * Store portal POS catalog and walk-in / counter order creation.
 */
class PosController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsGroceryApiResponse;

    public function __construct(
        private readonly GroceryPosService $pos,
        private readonly StorePortalContext $portal
    ) {
    }

    /**
     * Return the POS catalog for the current store.
     */
    public function catalog(): JsonResponse
    {
        $this->authorizePos();

        $categories = $this->pos->getCatalog($this->portal->resolveCurrentStore());

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    }

    /**
     * Quote a POS cart (portal parity — live line totals before checkout).
     *
     * @bodyParam items object[] required Line items (grocery_product_id, quantity).
     */
    public function quote(Request $request): JsonResponse
    {
        $this->authorizePos();

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.grocery_product_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $quote = $this->pos->quote(
            $this->portal->resolveCurrentStore(),
            $validated['items']
        );

        return response()->json([
            'success' => true,
            'data' => $quote,
        ]);
    }

    /**
     * Create a POS order for the current store.
     *
     * @bodyParam payment_method string required Payment method (GroceryPosPaymentMethod values).
     * @bodyParam customer_name string optional Customer name.
     * @bodyParam customer_mobile string optional Customer mobile.
     * @bodyParam notes string optional Order notes.
     * @bodyParam items object[] required Line items (grocery_product_id, quantity).
     */
    public function storeOrder(Request $request): JsonResponse
    {
        $this->authorizePos();

        $validated = $request->validate([
            'payment_method' => 'required|string|in:'.implode(',', GroceryPosPaymentMethod::values()),
            'customer_name' => 'nullable|string|max:120',
            'customer_mobile' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.grocery_product_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $order = $this->pos->createOrder(
            $this->portal->resolveCurrentStore(),
            $request->user(),
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'Order placed successfully.',
            'data' => $order,
        ], 201);
    }

    /**
     * POS order receipt payload for the store app (portal receipt parity).
     */
    public function receipt(string $orderId): JsonResponse
    {
        $this->authorizePos();

        $store = $this->portal->resolveCurrentStore();
        $order = app(GroceryOrderService::class)->findForStore($store, $orderId);

        return response()->json([
            'success' => true,
            'data' => [
                'order' => $order,
                'store' => [
                    'id' => $store->id,
                    'name' => $store->name,
                    'address' => $store->address,
                ],
            ],
        ]);
    }

    /** Ensure the caller may use POS for the current store portal. */
    private function authorizePos(): void
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePos($portal);
    }
}
