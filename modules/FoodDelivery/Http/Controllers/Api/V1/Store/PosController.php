<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Enums\FoodPaymentMethod;
use Modules\FoodDelivery\Services\FoodOrderService;
use Modules\FoodDelivery\Services\FoodPosService;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Api-Store-Pos
 *
 * Store portal POS catalog and walk-in / counter order creation.
 */
class PosController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * PosController constructor.
     *
     * @param FoodPosService $pos
     * @param StorePortalContext $portal
     */
    public function __construct(
        private readonly FoodPosService $pos,
        private readonly StorePortalContext $portal
    ) {
    }

    /**
     * Return the POS menu catalog for the current store.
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
     * @bodyParam order_type string required Order type (FoodOrderType values).
     * @bodyParam items object[] required Line items with optional variants/addons.
     */
    public function quote(Request $request): JsonResponse
    {
        $this->authorizePos();

        $validated = $request->validate([
            'order_type' => 'required|string|in:'.implode(',', FoodOrderType::posValues()),
            'items' => 'required|array|min:1',
            'items.*.food_menu_item_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.variant_option_ids' => 'nullable|array',
            'items.*.variant_option_ids.*' => 'integer',
            'items.*.addons' => 'nullable|array',
            'items.*.addons.*.id' => 'required_with:items.*.addons|integer',
            'items.*.addons.*.qty' => 'nullable|integer|min:1',
        ]);

        $quote = $this->pos->quote(
            $this->portal->resolveCurrentStore(),
            $validated['items'],
            $validated['order_type']
        );

        return response()->json([
            'success' => true,
            'data' => $quote,
        ]);
    }

    /**
     * Create a POS order for the current store.
     *
     * @bodyParam order_type string required Order type (POS: dine_in / takeaway / pickup).
     * @bodyParam payment_method string required Payment method (FoodPaymentMethod values).
     * @bodyParam customer_name string optional Customer name.
     * @bodyParam customer_mobile string optional Customer mobile.
     * @bodyParam table_number string optional Table number for dine-in.
     * @bodyParam delivery_address string optional Unused for POS (delivery not offered).
     * @bodyParam delivery_lat number optional Delivery latitude.
     * @bodyParam delivery_lng number optional Delivery longitude.
     * @bodyParam notes string optional Order notes.
     * @bodyParam items object[] required Line items (food_menu_item_id, quantity, optional variants/addons).
     */
    public function storeOrder(Request $request): JsonResponse
    {
        $this->authorizePos();

        $validated = $request->validate([
            'order_type' => 'required|string|in:'.implode(',', FoodOrderType::posValues()),
            'payment_method' => 'required|string|in:'.implode(',', FoodPaymentMethod::values()),
            'customer_name' => 'nullable|string|max:120',
            'customer_mobile' => 'nullable|string|max:20',
            'table_number' => 'nullable|string|max:30',
            'delivery_address' => 'nullable|string|max:500',
            'delivery_lat' => 'nullable|numeric',
            'delivery_lng' => 'nullable|numeric',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.food_menu_item_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.variant_option_ids' => 'nullable|array',
            'items.*.variant_option_ids.*' => 'integer',
            'items.*.addons' => 'nullable|array',
            'items.*.addons.*.id' => 'required_with:items.*.addons|integer',
            'items.*.addons.*.qty' => 'nullable|integer|min:1',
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
        $order = app(FoodOrderService::class)->findForStore($store, $orderId);

        return response()->json([
            'success' => true,
            'data' => [
                'order' => $order,
                'store' => [
                    'id' => $store->id,
                    'name' => $store->name,
                    'address' => $store->address,
                    'phone' => $store->phone,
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
