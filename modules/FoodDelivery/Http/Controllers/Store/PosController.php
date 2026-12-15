<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Enums\FoodPaymentMethod;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Services\FoodPosService;

/**
 * @group Food-Store-POS
 *
 * Store portal point-of-sale catalog, quoting, order placement, and receipts.
 */
class PosController extends Controller
{
    use ResolvesStorePortal;

    /**
     * PosController constructor.
     *
     * @param FoodPosService $pos
     */
    public function __construct(private readonly FoodPosService $pos)
    {
    }

    /**
     * Render the POS terminal page for the active branch.
     */
    public function index(): Response
    {
        $this->ensurePosAccess();

        $store = $this->ownedStore();

        return Inertia::render('food-delivery/store/pos/index', array_merge($this->portalPageProps(), [
            'store' => $store,
            'orderTypes' => collect(FoodOrderType::posCases())->map(fn ($case) => [
                'value' => $case->value,
                'label' => $case->label(),
            ])->values(),
            'paymentMethods' => collect(FoodPaymentMethod::cases())->map(fn ($case) => [
                'value' => $case->value,
                'label' => $case->label(),
            ])->values(),
        ]));
    }

    /**
     * Return the POS menu catalog for the active branch.
     */
    public function catalog(): JsonResponse
    {
        if ($response = $this->requirePosAccess()) {
            return $response;
        }

        $categories = $this->pos->getCatalog($this->ownedStore());

        return response()->json(['categories' => $categories]);
    }

    /**
     * Quote a POS cart total for the given items and order type.
     */
    public function quote(Request $request): JsonResponse
    {
        if ($response = $this->requirePosAccess()) {
            return $response;
        }

        $validated = $request->validate([
            'order_type' => 'required|string|in:'.implode(',', FoodOrderType::posValues()),
            'items' => 'required|array|min:1',
            'items.*.food_menu_item_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.variant_option_ids' => 'nullable|array',
            'items.*.addons' => 'nullable|array',
        ]);

        $quote = $this->pos->quote(
            $this->ownedStore(),
            $validated['items'],
            $validated['order_type']
        );

        return response()->json($quote);
    }

    /**
     * Create a POS order for the active branch.
     */
    public function storeOrder(Request $request): JsonResponse
    {
        if ($response = $this->requirePosAccess()) {
            return $response;
        }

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
            'items.*.addons' => 'nullable|array',
        ]);

        $order = $this->pos->createOrder(
            $this->ownedStore(),
            $request->user(),
            $validated
        );

        return response()->json([
            'successMessage' => 'Order placed successfully.',
            'order' => $order,
            'receipt_url' => route('food-delivery.store.pos.receipt', $order->id),
        ]);
    }

    /**
     * Render the POS order receipt page.
     */
    public function receipt(string $orderId): Response
    {
        $this->ensurePosAccess();

        $store = $this->ownedStore();
        $order = app(\Modules\FoodDelivery\Services\FoodOrderService::class)->findForStore($store, $orderId);

        return Inertia::render('food-delivery/store/pos/receipt', array_merge($this->portalPageProps(), [
            'order' => $order,
            'store' => $store,
        ]));
    }

    /** Abort unless POS is available for the current portal account. */
    protected function ensurePosAccess(): void
    {
        if (! $this->portal()->canUsePos()) {
            abort(403, 'POS is not available for this account.');
        }
    }

    /** Return a 403 JSON response unless POS access is allowed. */
    protected function requirePosAccess(): ?JsonResponse
    {
        if (! $this->portal()->canUsePos()) {
            return response()->json([
                'alertMessage' => 'POS is available after your branch is approved and active.',
            ], 403);
        }

        return null;
    }
}
