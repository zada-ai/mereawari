<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Services\FoodOrderService;

/**
 * @group Food-Store-Orders
 *
 * Store portal order list, detail, status actions, and CSV export.
 */
class OrderController extends Controller
{
    use ResolvesStorePortal;

    /**
     * OrderController constructor.
     *
     * @param FoodOrderService $orders
     */
    public function __construct(private readonly FoodOrderService $orders)
    {
    }

    /**
     * Render the store orders index page.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('food-delivery/store/orders/index', array_merge($this->portalPageProps(), [
            'initialStatus' => $request->string('status')->toString() ?: 'placed',
        ]));
    }

    /**
     * Paginated list of orders for the active branch with filters.
     */
    public function list(Request $request): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $store = $this->ownedStore();
        $status = $request->string('status')->toString();

        $filterParams = [
            'channel' => $request->string('channel')->toString() ?: null,
            'order_type' => $request->string('order_type')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'payment' => $request->string('payment')->toString() ?: null,
            'payment_opt' => $request->filled('payment_opt') ? $request->integer('payment_opt') : null,
        ];

        $paginator = $this->orders->paginateForStore($store, array_merge($filterParams, [
            'status' => $status !== '' && $status !== 'all' ? $status : null,
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 15),
        ]));

        return response()->json([
            'orders' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'has_more' => $paginator->hasMorePages(),
                'status_counts' => $this->orders->statusCountsForStore($store, $filterParams),
            ],
        ]);
    }

    /**
     * Cancel expired placed orders for the active branch.
     */
    public function processExpired(): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $store = $this->ownedStore();
        $cancelled = $this->orders->cancelExpiredPlacedOrders((int) $store->id);

        return response()->json([
            'cancelled' => $cancelled,
        ]);
    }

    /**
     * Render the order detail page for the active branch.
     */
    public function show(string $orderId): Response
    {
        if (! $this->portal()->canManageOrders()) {
            abort(403);
        }

        $store = $this->ownedStore();
        $order = $this->orders->findForStore($store, $orderId);

        return Inertia::render('food-delivery/store/orders/show', array_merge($this->portalPageProps(), [
            'order' => $order,
            'statusOptions' => collect(FoodOrderStatus::cases())->map(fn ($case) => [
                'value' => $case->value,
                'label' => $case->label(),
            ])->values(),
        ]));
    }

    /**
     * Accept a placed order for the active branch.
     */
    public function accept(string $orderId): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $order = $this->orders->accept($this->ownedStore(), $orderId);

        return response()->json([
            'successMessage' => 'Order accepted.',
            'order' => $order,
        ]);
    }

    /**
     * Reject a placed order with an optional reason.
     */
    public function reject(Request $request, string $orderId): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
            'reason_code' => 'nullable|string|max:100',
        ]);

        $order = $this->orders->reject(
            $this->ownedStore(),
            $orderId,
            $validated['reason'] ?? null,
            $validated['reason_code'] ?? null
        );

        return response()->json([
            'successMessage' => 'Order rejected.',
            'order' => $order,
        ]);
    }

    /**
     * Mark an order as preparing.
     */
    public function preparing(string $orderId): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $order = $this->orders->markPreparing($this->ownedStore(), $orderId);

        return response()->json([
            'successMessage' => 'Order marked as preparing.',
            'order' => $order,
        ]);
    }

    /**
     * Mark an order as ready for pickup.
     */
    public function ready(string $orderId): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $order = $this->orders->markReady($this->ownedStore(), $orderId);

        return response()->json([
            'successMessage' => 'Order marked ready for pickup.',
            'order' => $order,
        ]);
    }

    /**
     * Mark an order as complete.
     */
    public function complete(string $orderId): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $order = $this->orders->markComplete($this->ownedStore(), $orderId);

        return response()->json([
            'successMessage' => 'Order marked complete.',
            'order' => $order,
        ]);
    }

    /**
     * Stream a CSV export of filtered orders for the active branch.
     */
    public function export(Request $request): StreamedResponse
    {
        if ($response = $this->requireOrderAccess()) {
            abort($response->getStatusCode(), 'Unauthorized');
        }

        $store = $this->ownedStore();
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
}
