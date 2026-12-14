<?php

namespace Modules\FoodDelivery\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\FoodDelivery\Models\FoodOrderItem;
use Modules\FoodDelivery\Models\FoodRefundRequest;
use Modules\FoodDelivery\Enums\FoodOrderChannel;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Services\FoodOrderRefundService;
use Modules\FoodDelivery\Services\FoodOrderDriverDispatchService;

/**
 * Store/admin order lifecycle: list/export, status transitions, reports, and order-number generation.
 *
 * Admin Inertia uses accept / markPreparing / markReady (and shares findForStore via those flows).
 */
class FoodOrderService
{
    /**
     * Paginate orders for a store portal list view.
     *
     * @param  FoodStore  $store
     * @param  array{status?: string, channel?: string, order_type?: string, date_from?: string, date_to?: string, payment_opt?: int, payment?: string, page?: int, per_page?: int}  $params
     */
    public function paginateForStore(FoodStore $store, array $params = []): LengthAwarePaginator
    {
        $perPage = min(max((int) ($params['per_page'] ?? 15), 1), 50);
        $page = max((int) ($params['page'] ?? 1), 1);

        $query = $this->storeOrdersQuery($store, $params)
            ->with(['user:id,name,mobile', 'items.menuItem:id,name,image'])
            ->latest();

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Count kitchen-stage orders for a store under the same non-status filters.
     *
     * Keys match store portal / app stage tabs: placed, store_accepted, preparing,
     * ready_for_pickup, delivered.
     *
     * @param  array{channel?: string, order_type?: string, date_from?: string, date_to?: string, payment_opt?: int|string|null, payment?: string|null}  $params
     * @return array<string, int>
     */
    public function statusCountsForStore(FoodStore $store, array $params = []): array
    {
        $filterParams = $params;
        unset($filterParams['status'], $filterParams['page'], $filterParams['per_page']);

        $statuses = [
            FoodOrderStatus::Placed->value,
            FoodOrderStatus::StoreAccepted->value,
            FoodOrderStatus::Preparing->value,
            FoodOrderStatus::ReadyForPickup->value,
            FoodOrderStatus::Delivered->value,
        ];

        $rows = $this->storeOrdersQuery($store, $filterParams)
            ->whereIn('status', $statuses)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $counts = array_fill_keys($statuses, 0);
        foreach ($rows as $status => $aggregate) {
            $key = $status instanceof FoodOrderStatus ? $status->value : (string) $status;
            if (array_key_exists($key, $counts)) {
                $counts[$key] = (int) $aggregate;
            }
        }

        return $counts;
    }

    /**
     * Export up to 5000 store orders matching filters (CSV / reports).
     *
     * @param  FoodStore  $store
     * @param  array{status?: string, channel?: string, order_type?: string, date_from?: string, date_to?: string, payment_opt?: int}  $params
     */
    public function exportForStore(FoodStore $store, array $params = []): Collection
    {
        return $this->storeOrdersQuery($store, $params)
            ->with(['user:id,name,mobile', 'items.menuItem:id,name'])
            ->latest()
            ->limit(5000)
            ->get();
    }

    /**
     * Resolve a report date range from a preset (today / 7d / 30d / custom).
     *
     * @return array{from: string, to: string}
     */
    public function resolveReportRange(?string $period, ?string $dateFrom, ?string $dateTo): array
    {
        $today = now()->toDateString();

        return match ($period) {
            '7d' => ['from' => now()->subDays(6)->toDateString(), 'to' => $today],
            '30d' => ['from' => now()->subDays(29)->toDateString(), 'to' => $today],
            'custom' => [
                'from' => $dateFrom ?: $today,
                'to' => $dateTo ?: $today,
            ],
            default => ['from' => $today, 'to' => $today],
        };
    }

    /**
     * Aggregate order report stats for a date range (store-scoped or platform-wide).
     *
     * @return array<string, mixed>
     */
    public function reportStats(?FoodStore $store, string $from, string $to, ?int $zoneId = null): array
    {
        $cancelled = $this->cancelledStatuses();
        $completed = [FoodOrderStatus::Delivered, FoodOrderStatus::Rated];

        $base = FoodOrder::query()
            ->where('status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to);

        if ($store) {
            $base->where('food_store_id', $store->id);
        } elseif ($zoneId) {
            $storeIds = FoodStore::query()->where('zone_id', $zoneId)->pluck('id');
            $base->whereIn('food_store_id', $storeIds);
        }

        $totalOrders = (clone $base)->count();
        $cancelledOrders = (clone $base)->whereIn('status', $cancelled)->count();
        $completedOrders = (clone $base)->whereIn('status', $completed)->count();
        $revenue = (float) (clone $base)->whereNotIn('status', $cancelled)->sum('store_price');
        $posOrders = (clone $base)->where('order_channel', FoodOrderChannel::Pos)->count();
        $onlineOrders = (clone $base)->where('order_channel', FoodOrderChannel::Online)->count();
        $posRevenue = (float) (clone $base)
            ->where('order_channel', FoodOrderChannel::Pos)
            ->whereNotIn('status', $cancelled)
            ->sum('store_price');
        $onlineRevenue = (float) (clone $base)
            ->where('order_channel', FoodOrderChannel::Online)
            ->whereNotIn('status', $cancelled)
            ->sum('store_price');

        $avgOrderValue = $totalOrders > 0 ? round($revenue / max($totalOrders - $cancelledOrders, 1), 2) : 0;
        $cancellationRate = $totalOrders > 0 ? round(($cancelledOrders / $totalOrders) * 100, 1) : 0;

        $dailyTrendQuery = FoodOrder::query()
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('SUM(CASE WHEN status NOT IN (?,?,?,?,?) THEN store_price ELSE 0 END) as revenue', [
                FoodOrderStatus::CancelledByUser->value,
                FoodOrderStatus::CancelledByStore->value,
                FoodOrderStatus::CancelledByDriver->value,
                FoodOrderStatus::CancelledByAdmin->value,
                FoodOrderStatus::AutoCancelled->value,
            ])
            ->where('status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to);

        if ($store) {
            $dailyTrendQuery->where('food_store_id', $store->id);
        } elseif ($zoneId) {
            $storeIds = FoodStore::query()->where('zone_id', $zoneId)->pluck('id');
            $dailyTrendQuery->whereIn('food_store_id', $storeIds);
        }

        $dailyTrend = $dailyTrendQuery
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->map(fn ($row) => [
                'day' => $row->day,
                'orders_count' => (int) $row->orders_count,
                'revenue' => (float) $row->revenue,
            ])
            ->values()
            ->all();

        $statusBreakdown = (clone $base)
            ->select('status')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->map(fn ($count, $status) => [
                'status' => $status,
                'count' => (int) $count,
            ])
            ->values()
            ->all();

        return [
            'from' => $from,
            'to' => $to,
            'total_orders' => $totalOrders,
            'completed_orders' => $completedOrders,
            'cancelled_orders' => $cancelledOrders,
            'revenue' => $revenue,
            'avg_order_value' => $avgOrderValue,
            'cancellation_rate' => $cancellationRate,
            'pos_orders' => $posOrders,
            'online_orders' => $onlineOrders,
            'pos_revenue' => $posRevenue,
            'online_revenue' => $onlineRevenue,
            'daily_trend' => $dailyTrend,
            'status_breakdown' => $statusBreakdown,
        ];
    }

    /**
     * Top-selling menu items for a store over a date range.
     *
     * @return array<int, array{name: string, quantity: int, revenue: float}>
     */
    public function topSellingItems(FoodStore $store, string $from, string $to, int $limit = 10): array
    {
        $cancelled = array_map(fn ($s) => $s->value, $this->cancelledStatuses());

        return FoodOrderItem::query()
            ->select('food_menu_items.name')
            ->selectRaw('SUM(food_order_items.quantity) as total_qty')
            ->selectRaw('SUM(food_order_items.price) as total_revenue')
            ->join('food_orders', 'food_orders.id', '=', 'food_order_items.food_order_id')
            ->join('food_menu_items', 'food_menu_items.id', '=', 'food_order_items.food_menu_item_id')
            ->where('food_orders.food_store_id', $store->id)
            ->whereNotIn('food_orders.status', $cancelled)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->groupBy('food_menu_items.id', 'food_menu_items.name')
            ->orderByDesc('total_qty')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'quantity' => (int) $row->total_qty,
                'revenue' => (float) $row->total_revenue,
            ])
            ->all();
    }

    /**
     * Delegate to StorePayoutService for the store payout summary card.
     *
     * @return array<string, mixed>
     */
    public function payoutSummary(FoodStore $store): array
    {
        return app(StorePayoutService::class)->summary($store);
    }

    /**
     * Paginate refund requests for orders belonging to a store.
     */
    public function paginateRefundsForStore(FoodStore $store, array $params = []): LengthAwarePaginator
    {
        $perPage = min(max((int) ($params['per_page'] ?? 15), 1), 50);
        $page = max((int) ($params['page'] ?? 1), 1);

        return FoodRefundRequest::query()
            ->with(['order:id,order_no,food_store_id,status,total_price,created_at', 'user:id,name,mobile'])
            ->whereHas('order', fn ($q) => $q->where('food_store_id', $store->id))
            ->latest()
            ->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * @param  array{status?: string, channel?: string, order_type?: string, date_from?: string, date_to?: string, payment_opt?: int|string|null, payment?: string|null}  $params
     */
    private function storeOrdersQuery(FoodStore $store, array $params)
    {
        $query = FoodOrder::query()
            ->where('food_store_id', $store->id)
            ->where('status', '!=', FoodOrderStatus::PendingPayment);

        if (! empty($params['status'])) {
            $query->where('status', $params['status']);
        }

        if (! empty($params['channel'])) {
            $query->where('order_channel', $params['channel']);
        }

        if (! empty($params['order_type'])) {
            $query->where('order_type', $params['order_type']);
        }

        if (! empty($params['date_from'])) {
            $query->whereDate('created_at', '>=', $params['date_from']);
        }

        if (! empty($params['date_to'])) {
            $query->whereDate('created_at', '<=', $params['date_to']);
        }

        $this->applyPaymentFilter($query, $params);

        return $query;
    }

    /**
     * Filter by checkout/POS payment options available when placing an order.
     *
     * App: cash (1), wallet (2), online/gateway incl. card+UPI (0).
     * POS: cash (1), card (method=card, opt 2), upi (method=upi, opt 3).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\Modules\FoodDelivery\Models\FoodOrder>  $query
     * @param  array{payment?: string|null, payment_opt?: int|string|null}  $params
     */
    private function applyPaymentFilter($query, array $params): void
    {
        $payment = isset($params['payment']) ? trim((string) $params['payment']) : '';

        if ($payment === '' && isset($params['payment_opt']) && $params['payment_opt'] !== '' && $params['payment_opt'] !== null) {
            // Legacy numeric payment_opt from older UI.
            $query->where('payment_opt', (int) $params['payment_opt']);

            return;
        }

        if ($payment === '') {
            return;
        }

        match ($payment) {
            'online' => $query->where('payment_opt', 0),
            'cash' => $query->where('payment_opt', 1),
            'wallet' => $query->where('payment_opt', 2)
                ->where(function ($q) {
                    $q->whereNull('payment_method')
                        ->orWhere('payment_method', 'wallet');
                }),
            'card' => $query->where('payment_method', 'card'),
            'upi' => $query->where(function ($q) {
                $q->where('payment_method', 'upi')
                    ->orWhere('payment_opt', 3);
            }),
            default => null,
        };
    }

    /**
     * @return array<int, FoodOrderStatus>
     */
    private function cancelledStatuses(): array
    {
        return [
            FoodOrderStatus::CancelledByUser,
            FoodOrderStatus::CancelledByStore,
            FoodOrderStatus::CancelledByDriver,
            FoodOrderStatus::CancelledByAdmin,
            FoodOrderStatus::AutoCancelled,
        ];
    }

    /**
     * Load an order scoped to a store (used by store portal and admin status actions).
     */
    public function findForStore(FoodStore $store, string $orderId): FoodOrder
    {
        return FoodOrder::query()
            ->where('food_store_id', $store->id)
            ->with(['user:id,name,mobile,email', 'items.menuItem:id,name,image,food_type', 'placedBy:id,name'])
            ->findOrFail($orderId);
    }

    /**
     * Accept a placed order (admin / store). Moves status to store_accepted and may dispatch a driver.
     */
    public function accept(FoodStore $store, string $orderId): FoodOrder
    {
        $order = $this->findForStore($store, $orderId);

        if ($order->status !== FoodOrderStatus::Placed) {
            abort(422, 'Only new orders can be accepted.');
        }

        $order->update(['status' => FoodOrderStatus::StoreAccepted]);

        $order = $order->fresh(['user', 'items.menuItem']);
        app(FoodStoreNotificationService::class)->notifyStatusChange($order);
        app(FoodCustomerNotificationService::class)->notifyStatusChange($order);
        app(FoodOrderDriverDispatchService::class)->onStoreAccepted($order);

        return $order;
    }

    /**
     * Reject / cancel an order on behalf of the store with optional reason.
     */
    public function reject(FoodStore $store, string $orderId, ?string $reason = null, ?string $reasonCode = null): FoodOrder
    {
        $order = $this->findForStore($store, $orderId);

        $allowed = [
            FoodOrderStatus::Placed,
            FoodOrderStatus::StoreAccepted,
            FoodOrderStatus::Preparing,
            FoodOrderStatus::ReadyForPickup,
            FoodOrderStatus::DriverAssigned,
        ];

        if (! in_array($order->status, $allowed, true)) {
            abort(422, 'This order can no longer be rejected.');
        }

        return app(FoodCancellationService::class)->executeCancel(
            $order,
            FoodOrderRefundService::CANCELLED_BY_STORE,
            FoodOrderStatus::CancelledByStore,
            $reasonCode,
            $reason
        );
    }

    /**
     * Mark an accepted order as preparing (admin / store).
     */
    public function markPreparing(FoodStore $store, string $orderId): FoodOrder
    {
        $order = $this->findForStore($store, $orderId);

        if ($order->status !== FoodOrderStatus::StoreAccepted) {
            abort(422, 'Order must be accepted before marking as preparing.');
        }

        $order->update(['status' => FoodOrderStatus::Preparing]);

        $order = $order->fresh(['user', 'items.menuItem']);
        app(FoodStoreNotificationService::class)->notifyStatusChange($order);
        app(FoodCustomerNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    /**
     * Mark an order ready for pickup (admin / store); may trigger driver dispatch.
     */
    public function markReady(FoodStore $store, string $orderId): FoodOrder
    {
        $order = $this->findForStore($store, $orderId);

        if (! in_array($order->status, [FoodOrderStatus::StoreAccepted, FoodOrderStatus::Preparing], true)) {
            abort(422, 'Order must be accepted or preparing before marking ready.');
        }

        $order->update(['status' => FoodOrderStatus::ReadyForPickup]);

        $order = $order->fresh(['user', 'items.menuItem']);
        app(FoodStoreNotificationService::class)->notifyStatusChange($order);
        app(FoodCustomerNotificationService::class)->notifyStatusChange($order);
        app(FoodOrderDriverDispatchService::class)->onReadyForPickup($order);

        return $order;
    }

    /**
     * Complete a non-delivery (pickup/POS) order when ready; finalizes store settlement.
     */
    public function markComplete(FoodStore $store, string $orderId): FoodOrder
    {
        $order = $this->findForStore($store, $orderId);

        if ($order->status !== FoodOrderStatus::ReadyForPickup) {
            abort(422, 'Order must be ready before marking complete.');
        }

        if ($order->order_type === FoodOrderType::Delivery) {
            abort(422, 'Delivery orders are completed when the driver finishes the trip.');
        }

        $order->update(['status' => FoodOrderStatus::Delivered]);

        $order = $order->fresh(['user', 'items.menuItem', 'store']);
        app(StoreEarningsService::class)->finalizeSettlement($order);
        app(FoodStoreNotificationService::class)->notifyStatusChange($order);
        app(FoodCustomerNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    /**
     * Auto-cancel placed orders past the unaccepted timeout (cron / console).
     *
     * @return int Number of orders cancelled
     */
    public function cancelExpiredPlacedOrders(?int $storeId = null): int
    {
        $minutes = max((int) (get_settings('food_order_auto_cancel_mins') ?: 15), 1);
        $cutoff = now()->subMinutes($minutes);
        $cancelled = 0;

        $query = FoodOrder::query()
            ->where('status', FoodOrderStatus::Placed)
            ->where('created_at', '<=', $cutoff);

        if ($storeId) {
            $query->where('food_store_id', $storeId);
        }

        $query->orderBy('id')->chunkById(50, function ($chunk) use (&$cancelled) {
            foreach ($chunk as $order) {
                try {
                    app(FoodCustomerOrderService::class)->cancelUnacceptedBySystem($order);
                    $cancelled++;
                } catch (\Throwable $e) {
                    Log::warning('Failed to auto-cancel unaccepted food order', [
                        'order_id' => $order->id,
                        'message' => $e->getMessage(),
                    ]);
                }
            }
        });

        return $cancelled;
    }

    /**
     * Today’s store dashboard counters (orders, revenue, pending/preparing).
     *
     * @return array{
     *   today_orders: int,
     *   today_revenue: float,
     *   pending_orders: int,
     *   preparing_orders: int,
     *   today_pos_orders: int,
     *   today_online_orders: int,
     *   today_pos_revenue: float,
     *   today_online_revenue: float
     * }
     */
    public function dashboardStats(FoodStore $store): array
    {
        $today = now()->toDateString();
        $cancelled = $this->cancelledStatuses();

        $baseQuery = FoodOrder::query()
            ->where('food_store_id', $store->id)
            ->whereDate('created_at', $today);

        return [
            'today_orders' => (clone $baseQuery)->count(),
            'today_revenue' => (float) (clone $baseQuery)
                ->whereNotIn('status', $cancelled)
                ->sum('store_price'),
            'pending_orders' => FoodOrder::query()
                ->where('food_store_id', $store->id)
                ->where('status', FoodOrderStatus::Placed)
                ->count(),
            'preparing_orders' => FoodOrder::query()
                ->where('food_store_id', $store->id)
                ->whereIn('status', [FoodOrderStatus::StoreAccepted, FoodOrderStatus::Preparing])
                ->count(),
            'today_pos_orders' => (clone $baseQuery)->where('order_channel', FoodOrderChannel::Pos)->count(),
            'today_online_orders' => (clone $baseQuery)->where('order_channel', FoodOrderChannel::Online)->count(),
            'today_pos_revenue' => (float) (clone $baseQuery)
                ->where('order_channel', FoodOrderChannel::Pos)
                ->whereNotIn('status', $cancelled)
                ->sum('store_price'),
            'today_online_revenue' => (float) (clone $baseQuery)
                ->where('order_channel', FoodOrderChannel::Online)
                ->whereNotIn('status', $cancelled)
                ->sum('store_price'),
        ];
    }

    /**
     * Generate a unique FO{ymd}{random} order number.
     */
    public static function generateOrderNo(): string
    {
        do {
            $orderNo = 'FO'.now()->format('ymd').strtoupper(Str::random(6));
        } while (FoodOrder::query()->where('order_no', $orderNo)->exists());

        return $orderNo;
    }
}
