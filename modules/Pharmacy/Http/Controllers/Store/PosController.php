<?php

namespace Modules\Pharmacy\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Enums\PharmacyPosPaymentMethod;
use Modules\Pharmacy\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Pharmacy\Services\PharmacyOrderService;
use Modules\Pharmacy\Services\PharmacyPosService;

/**
 * @group Pharmacy-Store-POS
 *
 * Store portal point-of-sale catalog, quoting, order placement, and receipts.
 */
class PosController extends Controller
{
    use ResolvesStorePortal;

    public function __construct(private readonly PharmacyPosService $pos)
    {
    }

    /**
     * Render the POS terminal page for the active branch.
     */
    public function index(): Response
    {
        $this->ensurePosAccess();

        $store = $this->ownedStore();

        return Inertia::render('pharmacy-delivery/store/pos/index', array_merge($this->portalPageProps(), [
            'store' => $store,
            'paymentMethods' => collect(PharmacyPosPaymentMethod::cases())->map(fn ($case) => [
                'value' => $case->value,
                'label' => $case->label(),
            ])->values(),
        ]));
    }

    /**
     * Return the POS catalog for the active branch.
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
     * Quote a POS cart total for the given items.
     */
    public function quote(Request $request): JsonResponse
    {
        if ($response = $this->requirePosAccess()) {
            return $response;
        }

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.pharmacy_product_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $quote = $this->pos->quote($this->ownedStore(), $validated['items']);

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
            'payment_method' => 'required|string|in:'.implode(',', PharmacyPosPaymentMethod::values()),
            'customer_name' => 'nullable|string|max:120',
            'customer_mobile' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.pharmacy_product_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $order = $this->pos->createOrder(
            $this->ownedStore(),
            $request->user(),
            $validated
        );

        return response()->json([
            'successMessage' => 'Order placed successfully.',
            'order' => $order,
            'receipt_url' => route('pharmacy-delivery.store.pos.receipt', $order->id),
        ]);
    }

    /**
     * Render the POS order receipt page.
     */
    public function receipt(string $orderId): Response
    {
        $this->ensurePosAccess();

        $store = $this->ownedStore();
        $order = app(PharmacyOrderService::class)->findForStore($store, $orderId);

        return Inertia::render('pharmacy-delivery/store/pos/receipt', array_merge($this->portalPageProps(), [
            'order' => $order,
            'store' => $store,
        ]));
    }
}
