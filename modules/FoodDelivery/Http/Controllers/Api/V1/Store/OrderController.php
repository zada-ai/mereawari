<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\FoodOrderService;
use Modules\FoodDelivery\Services\MenuPricingService;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Api-Store-Orders
 *
 * Store portal API for listing and advancing food order statuses.
 */
class OrderController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * OrderController constructor.
     *
     * @param FoodOrderService $orders
     * @param StorePortalContext $portal
     */
    public function __construct(
        private readonly FoodOrderService $orders,
        private readonly StorePortalContext $portal
    ) {
    }

    /**
     * Paginated orders for the current store (portal filter parity).
     *
     * @queryParam status string optional Order status filter, or `all`.
     * @queryParam channel string optional `online` or `pos`.
     * @queryParam order_type string optional delivery / pickup / dine_in.
     * @queryParam date_from string optional YYYY-MM-DD.
     * @queryParam date_to string optional YYYY-MM-DD.
     * @queryParam payment string optional online|cash|wallet|card|upi.
     * @queryParam payment_opt integer optional legacy numeric payment filter.
     * @queryParam page integer optional Page number (default 1).
     * @queryParam per_page integer optional Page size (default 15).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeStoreOwner();

        $store = $this->portal->resolveCurrentStore();
        $status = $request->string('status')->toString();

        $paginator = $this->orders->paginateForStore($store, [
            'status' => $status !== '' && $status !== 'all' ? $status : null,
            'channel' => $request->string('channel')->toString() ?: null,
            'order_type' => $request->string('order_type')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'payment' => $request->string('payment')->toString() ?: null,
            'payment_opt' => $request->filled('payment_opt') ? $request->integer('payment_opt') : null,
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 15),
        ]);

        $filterParams = [
            'channel' => $request->string('channel')->toString() ?: null,
            'order_type' => $request->string('order_type')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'payment' => $request->string('payment')->toString() ?: null,
            'payment_opt' => $request->filled('payment_opt') ? $request->integer('payment_opt') : null,
        ];

        $meta = $this->paginationMeta($paginator);
        // Same source as store portal `orderAutoCancelMins` (web countdown).
        $meta['order_auto_cancel_mins'] = $this->orderAutoCancelMins();
        $meta['status_counts'] = $this->orders->statusCountsForStore($store, $filterParams);

        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'meta' => $meta,
        ]);
    }

    /**
     * Cancel expired placed orders for the active branch (web portal parity).
     */
    public function processExpired(): JsonResponse
    {
        $this->authorizeStoreOwner();

        $store = $this->portal->resolveCurrentStore();
        $cancelled = $this->orders->cancelExpiredPlacedOrders((int) $store->id);

        return response()->json([
            'success' => true,
            'data' => [
                'cancelled' => $cancelled,
            ],
        ]);
    }

    /**
     * Stream a CSV export of filtered orders for the active branch.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorizeStoreOwner();

        $store = $this->portal->resolveCurrentStore();
        $status = $request->string('status')->toString();

        $orders = $this->orders->exportForStore($store, [
            'status' => $status !== '' && $status !== 'all' ? $status : null,
            'channel' => $request->string('channel')->toString() ?: null,
            'order_type' => $request->string('order_type')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'payment' => $request->string('payment')->toString() ?: null,
            'payment_opt' => $request->filled('payment_opt') ? $request->integer('payment_opt') : null,
        ]);

        $filename = 'orders-'.$store->slug.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($orders) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Order No',
                'Date',
                'Customer',
                'Channel',
                'Status',
                'Items',
                'Subtotal',
                'Delivery Fee',
                'Discount',
                'Total',
                'Store Earnings',
                'Payment',
                'Paid',
            ]);

            foreach ($orders as $order) {
                $itemNames = $order->items->map(fn ($line) => $line->menuItem?->name.' x'.$line->quantity)->implode('; ');
                fputcsv($handle, [
                    $order->order_no,
                    $order->created_at?->format('Y-m-d H:i'),
                    $order->user?->name ?? $order->customer_name ?? '',
                    $order->order_channel?->value ?? $order->order_channel,
                    $order->status?->value ?? $order->status,
                    $itemNames,
                    $order->base_price,
                    $order->delivery_fee,
                    $order->discount,
                    $order->total_price,
                    $order->store_price,
                    $order->payment_opt,
                    $order->is_paid ? 'Yes' : 'No',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Return a single order belonging to the current store.
     *
     * @urlParam orderId string required Food order id.
     */
    public function show(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->findForStore($this->portal->resolveCurrentStore(), $orderId);

        $order->items->each(function ($line) {
            $line->setAttribute('variant_labels', $line->variant_labels ?? ($line->menuItem && is_array($line->variations) ? app(MenuPricingService::class)->variantLabels($line->menuItem, $line->variations) : []));
            $line->setAttribute('addon_labels', $line->addon_labels ?? ($line->menuItem && is_array($line->variations) ? app(MenuPricingService::class)->addonLabels($line->menuItem, $line->variations) : []));
        });

        return response()->json([
            'success' => true,
            'data' => $order,
        ]);
    }

    /**
     * Accept a placed order for the current store.
     *
     * @urlParam orderId string required Food order id.
     */
    public function accept(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->accept($this->portal->resolveCurrentStore(), $orderId);

        return response()->json([
            'success' => true,
            'message' => 'Order accepted.',
            'data' => $order,
        ]);
    }

    /**
     * Reject a placed order for the current store.
     *
     * @urlParam orderId string required Food order id.
     * @bodyParam reason string optional Rejection note (max 500).
     * @bodyParam reason_code string optional Rejection reason code (max 100).
     */
    public function reject(Request $request, string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
            'reason_code' => 'nullable|string|max:100',
        ]);

        $order = $this->orders->reject(
            $this->portal->resolveCurrentStore(),
            $orderId,
            $validated['reason'] ?? null,
            $validated['reason_code'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Order rejected.',
            'data' => $order,
        ]);
    }

    /**
     * Mark an accepted order as preparing.
     *
     * @urlParam orderId string required Food order id.
     */
    public function preparing(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->markPreparing($this->portal->resolveCurrentStore(), $orderId);

        return response()->json([
            'success' => true,
            'message' => 'Order marked as preparing.',
            'data' => $order,
        ]);
    }

    /**
     * Mark an order ready for driver pickup.
     *
     * @urlParam orderId string required Food order id.
     */
    public function ready(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->markReady($this->portal->resolveCurrentStore(), $orderId);

        return response()->json([
            'success' => true,
            'message' => 'Order marked ready for pickup.',
            'data' => $order,
        ]);
    }

    /**
     * Mark an order complete (typically pickup / dine-in flows).
     *
     * @urlParam orderId string required Food order id.
     */
    public function complete(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->markComplete($this->portal->resolveCurrentStore(), $orderId);

        return response()->json([
            'success' => true,
            'message' => 'Order marked complete.',
            'data' => $order,
        ]);
    }

    /** Ensure the caller may manage store orders via the portal. */
    private function authorizeStoreOwner(): void
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);
    }

    /** Minutes until an unaccepted placed order auto-cancels (portal parity). */
    private function orderAutoCancelMins(): int
    {
        return max((int) (get_settings('food_order_auto_cancel_mins') ?: 15), 1);
    }
}
