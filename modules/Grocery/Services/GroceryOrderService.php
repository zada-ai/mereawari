<?php

namespace Modules\Grocery\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Grocery\Enums\GroceryOrderChannel;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Enums\GroceryOrderType;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Grocery\Models\GroceryOrderItem;
use Modules\Grocery\Models\GroceryRefundRequest;
use Modules\Grocery\Models\GroceryStore;

/**
 * Store/admin order lifecycle: list, status transitions, dashboard stats, and order-number generation.
 */
class GroceryOrderService
{
    /**
     * @param  array{status?: string, channel?: string, date_from?: string, date_to?: string, page?: int, per_page?: int}  $params
     */
    public function paginateForStore(GroceryStore $store, array $params = []): LengthAwarePaginator
    {
        $perPage = min(max((int) ($params['per_page'] ?? 15), 1), 50);
        $page = max((int) ($params['page'] ?? 1), 1);

        return $this->storeOrdersQuery($store, $params)
            ->with(['user:id,name,mobile', 'items.product:id,name,image'])
            ->latest()
            ->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * @param  array{status?: string, channel?: string, date_from?: string, date_to?: string}  $params
     * @return Collection<int, GroceryOrder>
     */
    public function exportForStore(GroceryStore $store, array $params = []): Collection
    {
        return $this->storeOrdersQuery($store, $params)
            ->with(['user:id,name,mobile', 'items.product:id,name'])
            ->latest()
            ->limit(5000)
            ->get();
    }

    /**
     * Kitchen-stage-equivalent counts: placed, store_accepted, picking, packed, ready_for_pickup, delivered.
     *
     * @return array<string, int>
     */
    public function statusCountsForStore(GroceryStore $store, array $params = []): array
    {
        $filterParams = $params;
        unset($filterParams['status'], $filterParams['page'], $filterParams['per_page']);

        $statuses = [
            GroceryOrderStatus::Placed->value,
            GroceryOrderStatus::StoreAccepted->value,
            GroceryOrderStatus::Picking->value,
            GroceryOrderStatus::Packed->value,
            GroceryOrderStatus::ReadyForPickup->value,
            GroceryOrderStatus::Delivered->value,
        ];

        $rows = $this->storeOrdersQuery($store, $filterParams)
            ->whereIn('status', $statuses)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $counts = array_fill_keys($statuses, 0);
        foreach ($rows as $status => $aggregate) {
            $key = $status instanceof GroceryOrderStatus ? $status->value : (string) $status;
            if (array_key_exists($key, $counts)) {
                $counts[$key] = (int) $aggregate;
            }
        }

        return $counts;
    }

    public function findForStore(GroceryStore $store, string $orderId): GroceryOrder
    {
        return GroceryOrder::query()
            ->where('grocery_store_id', $store->id)
            ->with(['user:id,name,mobile,email', 'items.product:id,name,image', 'placedBy:id,name'])
            ->findOrFail($orderId);
    }

    public function accept(GroceryStore $store, string $orderId): GroceryOrder
    {
        $order = $this->findForStore($store, $orderId);

        if ($order->status !== GroceryOrderStatus::Placed) {
            abort(422, 'Only new orders can be accepted.');
        }

        $order->update(['status' => GroceryOrderStatus::StoreAccepted]);
        $order = $order->fresh(['user', 'items.product']);
        app(GroceryOrderDriverDispatchService::class)->onStoreAccepted($order);
        app(GroceryStoreNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    public function reject(GroceryStore $store, string $orderId, ?string $reason = null, ?string $reasonCode = null): GroceryOrder
    {
        $order = $this->findForStore($store, $orderId);

        $allowed = [
            GroceryOrderStatus::Placed,
            GroceryOrderStatus::StoreAccepted,
            GroceryOrderStatus::Picking,
            GroceryOrderStatus::Packed,
            GroceryOrderStatus::ReadyForPickup,
            GroceryOrderStatus::DriverAssigned,
        ];

        if (! in_array($order->status, $allowed, true)) {
            abort(422, 'This order can no longer be rejected.');
        }

        return app(GroceryCancellationService::class)->executeCancel(
            $order,
            GroceryOrderRefundService::CANCELLED_BY_STORE,
            GroceryOrderStatus::CancelledByStore,
            $reasonCode,
            $reason
        );
    }

    public function markPicking(GroceryStore $store, string $orderId): GroceryOrder
    {
        $order = $this->findForStore($store, $orderId);

        if ($order->status !== GroceryOrderStatus::StoreAccepted) {
            abort(422, 'Order must be accepted before marking as picking.');
        }

        $order->update(['status' => GroceryOrderStatus::Picking]);
        $order = $order->fresh(['user', 'items.product']);
        app(GroceryStoreNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    public function markPacked(GroceryStore $store, string $orderId): GroceryOrder
    {
        $order = $this->findForStore($store, $orderId);

        if (! in_array($order->status, [GroceryOrderStatus::StoreAccepted, GroceryOrderStatus::Picking], true)) {
            abort(422, 'Order must be accepted or picking before marking packed.');
        }

        $order->update(['status' => GroceryOrderStatus::Packed]);
        $order = $order->fresh(['user', 'items.product']);
        app(GroceryStoreNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    public function markReady(GroceryStore $store, string $orderId): GroceryOrder
    {
        $order = $this->findForStore($store, $orderId);

        if (! in_array($order->status, [GroceryOrderStatus::StoreAccepted, GroceryOrderStatus::Picking, GroceryOrderStatus::Packed], true)) {
            abort(422, 'Order must be accepted, picking, or packed before marking ready.');
        }

        $order->update(['status' => GroceryOrderStatus::ReadyForPickup]);
        $order = $order->fresh(['user', 'items.product']);
        app(GroceryOrderDriverDispatchService::class)->onReadyForPickup($order);
        app(GroceryStoreNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    /** Complete a non-delivery (pickup) order when ready; finalizes store settlement. */
    public function markComplete(GroceryStore $store, string $orderId): GroceryOrder
    {
        $order = $this->findForStore($store, $orderId);

        if ($order->status !== GroceryOrderStatus::ReadyForPickup) {
            abort(422, 'Order must be ready before marking complete.');
        }

        if ($order->type === GroceryOrderType::Delivery) {
            abort(422, 'Delivery orders are completed when the driver finishes the trip.');
        }

        $order->update(['status' => GroceryOrderStatus::Delivered]);
        $order = $order->fresh(['user', 'items.product', 'store']);
        app(StoreEarningsService::class)->finalizeSettlement($order);
        app(GroceryStoreNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    /** Auto-cancel placed orders past the unaccepted timeout (cron / console). */
    public function cancelExpiredPlacedOrders(?int $storeId = null): int
    {
        $minutes = max((int) (get_settings('grocery_order_auto_cancel_mins') ?: 15), 1);
        $cutoff = now()->subMinutes($minutes);
        $cancelled = 0;

        $query = GroceryOrder::query()->where('status', GroceryOrderStatus::Placed)->where('created_at', '<=', $cutoff);

        if ($storeId) {
            $query->where('grocery_store_id', $storeId);
        }

        $query->orderBy('id')->chunkById(50, function ($chunk) use (&$cancelled) {
            foreach ($chunk as $order) {
                try {
                    app(GroceryCancellationService::class)->executeCancel(
                        $order,
                        GroceryOrderRefundService::CANCELLED_BY_AUTO,
                        GroceryOrderStatus::AutoCancelled,
                        'sys_unaccepted',
                        'Store did not accept in time'
                    );
                    $cancelled++;
                } catch (\Throwable $e) {
                    Log::warning('Failed to auto-cancel unaccepted grocery order', ['order_id' => $order->id, 'message' => $e->getMessage()]);
                }
            }
        });

        return $cancelled;
    }

    /**
     * @return array{today_orders: int, today_revenue: float, pending_orders: int, picking_orders: int, today_pos_orders: int, today_online_orders: int, today_pos_revenue: float, today_online_revenue: float}
     */
    public function dashboardStats(GroceryStore $store): array
    {
        $today = now()->toDateString();
        $cancelled = $this->cancelledStatuses();

        $baseQuery = GroceryOrder::query()->where('grocery_store_id', $store->id)->whereDate('created_at', $today);

        return [
            'today_orders' => (clone $baseQuery)->count(),
            'today_revenue' => (float) (clone $baseQuery)->whereNotIn('status', $cancelled)->sum('store_price'),
            'pending_orders' => GroceryOrder::query()->where('grocery_store_id', $store->id)->where('status', GroceryOrderStatus::Placed)->count(),
            'picking_orders' => GroceryOrder::query()->where('grocery_store_id', $store->id)
                ->whereIn('status', [GroceryOrderStatus::StoreAccepted, GroceryOrderStatus::Picking, GroceryOrderStatus::Packed])
                ->count(),
            'today_pos_orders' => (clone $baseQuery)->where('channel', GroceryOrderChannel::Pos)->count(),
            'today_online_orders' => (clone $baseQuery)->where('channel', GroceryOrderChannel::Online)->count(),
            'today_pos_revenue' => (float) (clone $baseQuery)
                ->where('channel', GroceryOrderChannel::Pos)
                ->whereNotIn('status', $cancelled)
                ->sum('store_price'),
            'today_online_revenue' => (float) (clone $baseQuery)
                ->where('channel', GroceryOrderChannel::Online)
                ->whereNotIn('status', $cancelled)
                ->sum('store_price'),
        ];
    }

    public function paginateRefundsForStore(GroceryStore $store, array $params = []): LengthAwarePaginator
    {
        $perPage = min(max((int) ($params['per_page'] ?? 15), 1), 50);
        $page = max((int) ($params['page'] ?? 1), 1);

        return GroceryRefundRequest::query()
            ->with(['order:id,order_no,grocery_store_id,status,total_price,created_at', 'user:id,name,mobile'])
            ->whereHas('order', fn ($q) => $q->where('grocery_store_id', $store->id))
            ->latest()
            ->paginate($perPage, ['*'], 'page', $page);
    }

    /** Resolve a {from, to} date range for the given report period preset. */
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
     * Aggregate order report stats for a branch over a date range.
     *
     * @return array<string, mixed>
     */
    public function reportStats(GroceryStore $store, string $from, string $to): array
    {
        $cancelled = $this->cancelledStatuses();
        $completed = [GroceryOrderStatus::Delivered, GroceryOrderStatus::Rated];

        $base = GroceryOrder::query()
            ->where('grocery_store_id', $store->id)
            ->where('status', '!=', GroceryOrderStatus::PendingPayment)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to);

        $totalOrders = (clone $base)->count();
        $cancelledOrders = (clone $base)->whereIn('status', $cancelled)->count();
        $completedOrders = (clone $base)->whereIn('status', $completed)->count();
        $revenue = (float) (clone $base)->whereNotIn('status', $cancelled)->sum('store_price');
        $posOrders = (clone $base)->where('channel', GroceryOrderChannel::Pos)->count();
        $onlineOrders = (clone $base)->where('channel', GroceryOrderChannel::Online)->count();
        $posRevenue = (float) (clone $base)
            ->where('channel', GroceryOrderChannel::Pos)
            ->whereNotIn('status', $cancelled)
            ->sum('store_price');
        $onlineRevenue = (float) (clone $base)
            ->where('channel', GroceryOrderChannel::Online)
            ->whereNotIn('status', $cancelled)
            ->sum('store_price');

        $avgOrderValue = $totalOrders > 0 ? round($revenue / max($totalOrders - $cancelledOrders, 1), 2) : 0;
        $cancellationRate = $totalOrders > 0 ? round(($cancelledOrders / $totalOrders) * 100, 1) : 0;

        $cancelledValues = array_map(fn ($status) => $status->value, $cancelled);

        $dailyTrend = GroceryOrder::query()
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('SUM(CASE WHEN status NOT IN ('.implode(',', array_fill(0, count($cancelledValues), '?')).') THEN store_price ELSE 0 END) as revenue', $cancelledValues)
            ->where('grocery_store_id', $store->id)
            ->where('status', '!=', GroceryOrderStatus::PendingPayment)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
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
     * Top-selling products for a branch over a date range.
     *
     * @return array<int, array{name: string, quantity: int, revenue: float}>
     */
    public function topSellingItems(GroceryStore $store, string $from, string $to, int $limit = 10): array
    {
        $cancelled = array_map(fn ($s) => $s->value, $this->cancelledStatuses());

        return GroceryOrderItem::query()
            ->select('grocery_products.name')
            ->selectRaw('SUM(grocery_order_items.quantity) as total_qty')
            ->selectRaw('SUM(grocery_order_items.price) as total_revenue')
            ->join('grocery_orders', 'grocery_orders.id', '=', 'grocery_order_items.grocery_order_id')
            ->join('grocery_products', 'grocery_products.id', '=', 'grocery_order_items.grocery_product_id')
            ->where('grocery_orders.grocery_store_id', $store->id)
            ->whereNotIn('grocery_orders.status', $cancelled)
            ->whereDate('grocery_orders.created_at', '>=', $from)
            ->whereDate('grocery_orders.created_at', '<=', $to)
            ->groupBy('grocery_products.id', 'grocery_products.name')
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

    /** Delegate to StorePayoutService for the store payout summary card. */
    public function payoutSummary(GroceryStore $store): array
    {
        return app(StorePayoutService::class)->summary($store);
    }

    /**
     * @return array<int, GroceryOrderStatus>
     */
    private function cancelledStatuses(): array
    {
        return [
            GroceryOrderStatus::CancelledByUser,
            GroceryOrderStatus::CancelledByStore,
            GroceryOrderStatus::CancelledByDriver,
            GroceryOrderStatus::CancelledByAdmin,
            GroceryOrderStatus::AutoCancelled,
        ];
    }

    private function storeOrdersQuery(GroceryStore $store, array $params)
    {
        $query = GroceryOrder::query()
            ->where('grocery_store_id', $store->id)
            ->where('status', '!=', GroceryOrderStatus::PendingPayment);

        if (! empty($params['status'])) {
            $query->where('status', $params['status']);
        }

        if (! empty($params['channel'])) {
            $query->where('channel', $params['channel']);
        }

        if (! empty($params['date_from'])) {
            $query->whereDate('created_at', '>=', $params['date_from']);
        }

        if (! empty($params['date_to'])) {
            $query->whereDate('created_at', '<=', $params['date_to']);
        }

        return $query;
    }

    /** Generate a unique GR{ymd}{random} order number. */
    public static function generateOrderNo(): string
    {
        do {
            $orderNo = 'GR'.now()->format('ymd').strtoupper(Str::random(6));
        } while (GroceryOrder::query()->where('order_no', $orderNo)->exists());

        return $orderNo;
    }
}
