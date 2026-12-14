<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\FoodCancellationService;
use Modules\FoodDelivery\Services\FoodCheckoutQuoteService;
use Modules\FoodDelivery\Services\FoodCheckoutService;
use Modules\FoodDelivery\Services\FoodCustomerOrderService;
use Modules\FoodDelivery\Services\FoodOrderTrackingService;
use Modules\FoodDelivery\Transformers\FoodOrderTransformer;

/**
 * @group Food-Api-Checkout
 *
 * Customer checkout quote/place order, order detail/tracking, and cancellation flows.
 */
class CheckoutController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * CheckoutController constructor.
     *
     * @param FoodCheckoutService $checkout
     * @param FoodCheckoutQuoteService $quote
     * @param FoodCustomerOrderService $orders
     * @param FoodOrderTransformer $orderTransformer
     * @param FoodOrderTrackingService $trackingService
     * @param FoodCancellationService $cancellations
     */
    public function __construct(
        private readonly FoodCheckoutService $checkout,
        private readonly FoodCheckoutQuoteService $quote,
        private readonly FoodCustomerOrderService $orders,
        private readonly FoodOrderTransformer $orderTransformer,
        private readonly FoodOrderTrackingService $trackingService,
        private readonly FoodCancellationService $cancellations,
    ) {}

    /**
     * Quote checkout totals for the current cart (delivery + optional promo).
     *
     * @bodyParam delivery_lat number optional Override delivery latitude.
     * @bodyParam delivery_lng number optional Override delivery longitude.
     * @bodyParam delivery_address string optional Override delivery address. Max 500 chars.
     * @bodyParam promo_code string optional Promo code to apply. Max 50 chars.
     */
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
     * Place an order from the current cart.
     *
     * @bodyParam payment_method string required One of: cash, wallet, online.
     * @bodyParam notes string optional Order notes. Max 500 chars.
     * @bodyParam delivery_lat number optional Override delivery latitude.
     * @bodyParam delivery_lng number optional Override delivery longitude.
     * @bodyParam delivery_address string optional Override delivery address. Max 500 chars.
     * @bodyParam promo_code string optional Promo code to apply. Max 50 chars.
     * @bodyParam idempotency_key string optional Client idempotency key (or send Idempotency-Key header).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:cash,wallet,online'],
            'notes' => ['nullable', 'string', 'max:500'],
            'delivery_lat' => ['nullable', 'numeric'],
            'delivery_lng' => ['nullable', 'numeric'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $headerKey = $request->header('Idempotency-Key');
        if (! empty($headerKey) && empty($validated['idempotency_key'])) {
            $validated['idempotency_key'] = $headerKey;
        }

        $order = $this->checkout->checkout($request->user(), $validated);

        return $this->success($this->orderTransformer->transform($order), [], 201);
    }

    /**
     * Return a single order owned by the authenticated customer.
     *
     * @urlParam orderId string required Order id.
     */
    public function showOrder(Request $request, string $orderId): JsonResponse
    {
        $order = $this->orders->findForUser($request->user(), $orderId);

        return $this->success($this->orderTransformer->transform($order));
    }

    /**
     * Return live tracking payload for a customer order.
     *
     * @urlParam orderId string required Order id.
     */
    public function showOrderTracking(Request $request, string $orderId): JsonResponse
    {
        $order = $this->orders->findForUser($request->user(), $orderId);

        return $this->success($this->trackingService->transformTrackingResponse($order));
    }

    /**
     * Return the cancellation policy applicable to an order.
     *
     * @urlParam orderId string required Order id.
     */
    public function cancellationPolicy(Request $request, string $orderId): JsonResponse
    {
        $order = $this->orders->findForUser($request->user(), $orderId);

        return $this->success($this->cancellations->policyForOrder($order));
    }

    /**
     * Quote cancellation fees/refund for an order before confirming cancel.
     *
     * @urlParam orderId string required Order id.
     * @bodyParam reason_code string optional Cancellation reason code. Max 100 chars.
     */
    public function cancellationQuote(Request $request, string $orderId): JsonResponse
    {
        $validated = $request->validate([
            'reason_code' => ['nullable', 'string', 'max:100'],
        ]);

        $order = $this->orders->findForUser($request->user(), $orderId);

        return $this->success($this->cancellations->quote(
            $order,
            'user',
            $validated['reason_code'] ?? null
        ));
    }

    /**
     * List cancellation reasons for an actor (defaults to customer).
     *
     * @queryParam actor string optional One of: customer, restaurant, driver, admin, system. Example: customer
     */
    public function cancellationReasons(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'actor' => ['nullable', 'string', 'in:customer,restaurant,driver,admin,system'],
        ]);

        return $this->success($this->cancellations->listReasons($validated['actor'] ?? 'customer'));
    }

    /**
     * Cancel an order owned by the authenticated customer.
     *
     * @urlParam orderId string required Order id.
     * @bodyParam reason string optional Free-text reason. Max 500 chars.
     * @bodyParam reason_code string optional Cancellation reason code. Max 100 chars.
     * @bodyParam idempotency_key string optional Idempotency key. Max 100 chars.
     */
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

    /**
     * List payment gateways available for food checkout (online payments).
     */
    public function paymentGateways(Request $request): JsonResponse
    {
        return $this->success(
            app(\App\Services\PaymentGatewayListService::class)->listForApi(false)
        );
    }
}
