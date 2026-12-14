<?php

namespace Modules\Grocery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Services\GroceryCancellationService;
use Modules\Grocery\Services\GroceryCheckoutQuoteService;
use Modules\Grocery\Services\GroceryCheckoutService;
use Modules\Grocery\Services\GroceryCustomerOrderService;
use Modules\Grocery\Services\GroceryOrderTrackingService;
use Modules\Grocery\Transformers\GroceryOrderTransformer;

/**
 * @group Grocery-Api-Checkout
 *
 * Customer checkout quote/place order, order detail/tracking, and cancellation flows.
 */
class CheckoutController extends Controller
{
    use FormatsGroceryApiResponse;

    public function __construct(
        private readonly GroceryCheckoutService $checkout,
        private readonly GroceryCheckoutQuoteService $quote,
        private readonly GroceryCustomerOrderService $orders,
        private readonly GroceryOrderTransformer $orderTransformer,
        private readonly GroceryOrderTrackingService $trackingService,
        private readonly GroceryCancellationService $cancellations,
    ) {
    }

    public function quote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'delivery_lat' => ['nullable', 'numeric'],
            'delivery_lng' => ['nullable', 'numeric'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'promo_code' => ['nullable', 'string', 'max:50'],
        ]);

        return $this->success($this->quote->quote($request->user(), $validated));
    }

    /**
     * @bodyParam payment_method string required One of: cash, wallet.
     * @bodyParam promo_code string optional Promo code to apply. Max 50 chars.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:cash,wallet,online'],
            'notes' => ['nullable', 'string', 'max:500'],
            'delivery_lat' => ['nullable', 'numeric'],
            'delivery_lng' => ['nullable', 'numeric'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'promo_code' => ['nullable', 'string', 'max:50'],
        ]);

        $headerKey = $request->header('Idempotency-Key');
        if (! empty($headerKey) && empty($validated['idempotency_key'])) {
            $validated['idempotency_key'] = $headerKey;
        }

        $order = $this->checkout->checkout($request->user(), $validated);

        return $this->success($this->orderTransformer->transform($order), [], 201);
    }

    public function showOrder(Request $request, string $orderId): JsonResponse
    {
        $order = $this->orders->findForUser($request->user(), $orderId);

        return $this->success($this->orderTransformer->transform($order));
    }

    public function paymentGateways(Request $request): JsonResponse
    {
        return $this->success(
            app(\App\Services\PaymentGatewayListService::class)->listForApi(false)
        );
    }

    public function showOrderTracking(Request $request, string $orderId): JsonResponse
    {
        $order = $this->orders->findForUser($request->user(), $orderId);

        return $this->success($this->trackingService->transformTrackingResponse($order));
    }

    public function cancellationPolicy(Request $request, string $orderId): JsonResponse
    {
        $order = $this->orders->findForUser($request->user(), $orderId);

        return $this->success($this->cancellations->policyForOrder($order));
    }

    public function cancellationQuote(Request $request, string $orderId): JsonResponse
    {
        $validated = $request->validate(['reason_code' => ['nullable', 'string', 'max:100']]);
        $order = $this->orders->findForUser($request->user(), $orderId);

        return $this->success($this->cancellations->quote($order, 'user', $validated['reason_code'] ?? null));
    }

    public function cancellationReasons(Request $request): JsonResponse
    {
        $validated = $request->validate(['actor' => ['nullable', 'string', 'in:customer,store,driver,admin,system']]);

        return $this->success($this->cancellations->listReasons($validated['actor'] ?? 'customer'));
    }

    public function cancelOrder(Request $request, string $orderId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
            'reason_code' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $order = $this->orders->cancelByUser(
            $request->user(),
            $orderId,
            $validated['reason'] ?? null,
            $validated['reason_code'] ?? null,
            $validated['idempotency_key'] ?? null
        );

        return $this->success($this->orderTransformer->transform($order));
    }
}
