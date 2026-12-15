<?php

namespace Modules\Grocery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Modules\Grocery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Services\GroceryOrderService;
use Modules\Grocery\Services\StorePortalContext;

/**
 * @group Grocery-Api-Store-Orders
 *
 * Store portal API for listing and advancing grocery order statuses.
 */
class OrderController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsGroceryApiResponse;

    public function __construct(
        private readonly GroceryOrderService $orders,
        private readonly StorePortalContext $portal,
    ) {
    }

    /**
     * @queryParam status string optional Order status filter, or `all`.
     * @queryParam channel string optional online|pos.
     * @queryParam date_from string optional YYYY-MM-DD.
     * @queryParam date_to string optional YYYY-MM-DD.
     * @queryParam page integer optional Page number (default 1).
     * @queryParam per_page integer optional Page size (default 15).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeStoreOwner();

        $store = $this->portal->resolveCurrentStore();
        $status = $request->string('status')->toString();

        $filterParams = [
            'channel' => $request->string('channel')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
        ];

        $paginator = $this->orders->paginateForStore($store, array_merge($filterParams, [
            'status' => $status !== '' && $status !== 'all' ? $status : null,
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 15),
        ]));

        $meta = $this->paginationMeta($paginator);
        $meta['order_auto_cancel_mins'] = max((int) (get_settings('grocery_order_auto_cancel_mins') ?: 15), 1);
        $meta['status_counts'] = $this->orders->statusCountsForStore($store, $filterParams);

        return response()->json(['success' => true, 'data' => $paginator->items(), 'meta' => $meta]);
    }

    /**
     * @queryParam status string optional Order status filter, or `all`.
     * @queryParam channel string optional online|pos.
     * @queryParam date_from string optional YYYY-MM-DD.
     * @queryParam date_to string optional YYYY-MM-DD.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorizeStoreOwner();

        $store = $this->portal->resolveCurrentStore();
        $status = $request->string('status')->toString();

        $orders = $this->orders->exportForStore($store, [
            'status' => $status !== '' && $status !== 'all' ? $status : null,
            'channel' => $request->string('channel')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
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
                $itemNames = $order->items->map(fn ($line) => $line->product?->name.' x'.$line->quantity)->implode('; ');
                fputcsv($handle, [
                    $order->order_no,
                    $order->created_at?->format('Y-m-d H:i'),
                    $order->user?->name ?? $order->customer_name ?? '',
                    $order->channel?->value ?? $order->channel,
                    $order->status?->value ?? $order->status,
                    $itemNames,
                    $order->base_price,
                    $order->delivery_fee,
                    $order->discount,
                    $order->total_price,
                    $order->store_price,
                    $order->payment_method?->value ?? $order->payment_method,
                    $order->is_paid ? 'Yes' : 'No',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function processExpired(): JsonResponse
    {
        $this->authorizeStoreOwner();

        $store = $this->portal->resolveCurrentStore();
        $cancelled = $this->orders->cancelExpiredPlacedOrders((int) $store->id);

        return response()->json(['success' => true, 'data' => ['cancelled' => $cancelled]]);
    }

    public function show(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->findForStore($this->portal->resolveCurrentStore(), $orderId);

        return response()->json(['success' => true, 'data' => $order]);
    }

    public function accept(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->accept($this->portal->resolveCurrentStore(), $orderId);

        return response()->json(['success' => true, 'message' => 'Order accepted.', 'data' => $order]);
    }

    public function reject(Request $request, string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $validated = $request->validate(['reason' => 'nullable|string|max:500', 'reason_code' => 'nullable|string|max:100']);

        $order = $this->orders->reject($this->portal->resolveCurrentStore(), $orderId, $validated['reason'] ?? null, $validated['reason_code'] ?? null);

        return response()->json(['success' => true, 'message' => 'Order rejected.', 'data' => $order]);
    }

    public function picking(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->markPicking($this->portal->resolveCurrentStore(), $orderId);

        return response()->json(['success' => true, 'message' => 'Order marked as picking.', 'data' => $order]);
    }

    public function packed(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->markPacked($this->portal->resolveCurrentStore(), $orderId);

        return response()->json(['success' => true, 'message' => 'Order marked as packed.', 'data' => $order]);
    }

    public function ready(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->markReady($this->portal->resolveCurrentStore(), $orderId);

        return response()->json(['success' => true, 'message' => 'Order marked ready for pickup.', 'data' => $order]);
    }

    public function complete(string $orderId): JsonResponse
    {
        $this->authorizeStoreOwner();

        $order = $this->orders->markComplete($this->portal->resolveCurrentStore(), $orderId);

        return response()->json(['success' => true, 'message' => 'Order marked complete.', 'data' => $order]);
    }

    private function authorizeStoreOwner(): void
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);
    }
}
