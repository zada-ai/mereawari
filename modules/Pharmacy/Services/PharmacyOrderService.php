<?php

namespace Modules\Pharmacy\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Pharmacy\Enums\PharmacyOrderChannel;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Enums\PharmacyOrderType;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyOrderItem;
use Modules\Pharmacy\Models\PharmacyRefundRequest;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * Store/admin order lifecycle: list, status transitions, dashboard stats, and order-number generation.
 */
class PharmacyOrderService
{
    /**
     * @param  array{status?: string, channel?: string, date_from?: string, date_to?: string, page?: int, per_page?: int}  $params
     */
    public function paginateForStore(PharmacyStore $store, array $params = []): LengthAwarePaginator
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
     * @return Collection<int, PharmacyOrder>
     */
    public function exportForStore(PharmacyStore $store, array $params = []): Collection
    {
        return $this->storeOrdersQuery($store, $params)
            ->with(['user:id,name,mobile', 'items.product:id,name'])
            ->latest()
            ->limit(5000)
            ->get();
    }

    /**
     * Stage counts: placed, awaiting_rx_verification, store_accepted, dispensing, ready_for_pickup, delivered.
     *
     * @return array<string, int>
     */
    public function statusCountsForStore(PharmacyStore $store, array $params = []): array
    {
        $filterParams = $params;
        unset($filterParams['status'], $filterParams['page'], $filterParams['per_page']);

        $statuses = [
            PharmacyOrderStatus::Placed->value,
            PharmacyOrderStatus::AwaitingRxVerification->value,
            PharmacyOrderStatus::StoreAccepted->value,
            PharmacyOrderStatus::Dispensing->value,
            PharmacyOrderStatus::ReadyForPickup->value,
            PharmacyOrderStatus::Delivered->value,
        ];

        $rows = $this->storeOrdersQuery($store, $filterParams)
            ->whereIn('status', $statuses)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $counts = array_fill_keys($statuses, 0);
        foreach ($rows as $status => $aggregate) {
            $key = $status instanceof PharmacyOrderStatus ? $status->value : (string) $status;
            if (array_key_exists($key, $counts)) {
                $counts[$key] = (int) $aggregate;
            }
        }

        return $counts;
    }

    public function findForStore(PharmacyStore $store, string $orderId): PharmacyOrder
    {
        return PharmacyOrder::query()
            ->where('pharmacy_store_id', $store->id)
            ->with(['user:id,name,mobile,email', 'items.product:id,name,image', 'placedBy:id,name'])
            ->findOrFail($orderId);
    }

    public function accept(PharmacyStore $store, string $orderId): PharmacyOrder
    {
        $order = $this->findForStore($store, $orderId);

        if ($order->status !== PharmacyOrderStatus::Placed) {
            abort(422, 'Only new orders can be accepted.');
        }

        $order->update(['status' => PharmacyOrderStatus::StoreAccepted]);
        $order = $order->fresh(['user', 'items.product']);
        app(PharmacyOrderDriverDispatchService::class)->onStoreAccepted($order);
        app(PharmacyStoreNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    public function reject(PharmacyStore $store, string $orderId, ?string $reason = null, ?string $reasonCode = null): PharmacyOrder
    {
        $order = $this->findForStore($store, $orderId);

        $allowed = [
            PharmacyOrderStatus::Placed,
            PharmacyOrderStatus::StoreAccepted,
            PharmacyOrderStatus::Dispensing,
            PharmacyOrderStatus::ReadyForPickup,
            PharmacyOrderStatus::DriverAssigned,
        ];

        if (! in_array($order->status, $allowed, true)) {
            abort(422, 'This order can no longer be rejected.');
        }

        return app(PharmacyCancellationService::class)->executeCancel(
            $order,
            PharmacyOrderRefundService::CANCELLED_BY_STORE,
            PharmacyOrderStatus::CancelledByStore,
            $reasonCode,
            $reason
        );
    }

    public function markDispensing(PharmacyStore $store, string $orderId): PharmacyOrder
    {
        $order = $this->findForStore($store, $orderId);

        if ($order->status !== PharmacyOrderStatus::StoreAccepted) {
            abort(422, 'Order must be accepted before marking as dispensing.');
        }

        $order->update(['status' => PharmacyOrderStatus::Dispensing]);
        $order = $order->fresh(['user', 'items.product']);
        app(PharmacyStoreNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    public function markReady(PharmacyStore $store, string $orderId): PharmacyOrder
    {
        $order = $this->findForStore($store, $orderId);

        if (! in_array($order->status, [PharmacyOrderStatus::StoreAccepted, PharmacyOrderStatus::Dispensing], true)) {
            abort(422, 'Order must be accepted or dispensing before marking ready.');
        }

        $order->update(['status' => PharmacyOrderStatus::ReadyForPickup]);
        $order = $order->fresh(['user', 'items.product']);
        app(PharmacyOrderDriverDispatchService::class)->onReadyForPickup($order);
        app(PharmacyStoreNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    /** Complete a non-delivery (pickup) order when ready; finalizes store settlement. */
    public function markComplete(PharmacyStore $store, string $orderId): PharmacyOrder
    {
        $order = $this->findForStore($store, $orderId);

        if ($order->status !== PharmacyOrderStatus::ReadyForPickup) {
            abort(422, 'Order must be ready before marking complete.');
        }

        if ($order->type === PharmacyOrderType::Delivery) {
            abort(422, 'Delivery orders are completed when the driver finishes the trip.');
        }

        $order->update(['status' => PharmacyOrderStatus::Delivered]);
        $order = $order->fresh(['user', 'items.product', 'store']);
        app(StoreEarningsService::class)->finalizeSettlement($order);
        app(PharmacyStoreNotificationService::class)->notifyStatusChange($order);

        return $order;
    }

    /** Auto-cancel placed orders past the unaccepted timeout (cron / console). */
    public function cancelExpiredPlacedOrders(?int $storeId = null): int
    {
        $minutes = max((int) (get_settings('pharmacy_order_auto_cancel_mins') ?: 15), 1);
        $cutoff = now()->subMinutes($minutes);
        $cancelled = 0;

        $query = PharmacyOrder::query()->where('status', PharmacyOrderStatus::Placed)->where('created_at', '<=', $cutoff);

        if ($storeId) {
            $query->where('pharmacy_store_id', $storeId);
        }

        $query->orderBy('id')->chunkById(50, function ($chunk) use (&$cancelled) {
            foreach ($chunk as $order) {
                try {
                    app(PharmacyCancellationService::class)->executeCancel(
                        $order,
                        PharmacyOrderRefundService::CANCELLED_BY_AUTO,
                        PharmacyOrderStatus::AutoCancelled,
                        'sys_unaccepted',
                        'Store did not accept in time'
                    );
                    $cancelled++;
                } catch (\Throwable $e) {
                    Log::warning('Failed to auto-cancel unaccepted pharmacy order', ['order_id' => $order->id, 'message' => $e->getMessage()]);
                }
            }
        });

        return $cancelled;
    }

    /**
     * @return array{today_orders: int, today_revenue: float, pending_orders: int, awaiting_rx_orders: int, dispensing_orders: int, today_pos_orders: int, today_online_orders: int, today_pos_revenue: float, today_online_revenue: float}
     */
    public function dashboardStats(PharmacyStore $store): array
    {
        $today = now()->toDateString();
        $cancelled = $this->cancelledStatuses();

        $baseQuery = PharmacyOrder::query()->where('pharmacy_store_id', $store->id)->whereDate('created_at', $today);

        return [
            'today_orders' => (clone $baseQuery)->count(),
            'today_revenue' => (float) (clone $baseQuery)->whereNotIn('status', $cancelled)->sum('store_price'),
            'pending_orders' => PharmacyOrder::query()->where('pharmacy_store_id', $store->id)->where('status', PharmacyOrderStatus::Placed)->count(),
            'awaiting_rx_orders' => PharmacyOrder::query()->where('pharmacy_store_id', $store->id)->where('status', PharmacyOrderStatus::AwaitingRxVerification)->count(),
            'dispensing_orders' => PharmacyOrder::query()->where('pharmacy_store_id', $store->id)
                ->whereIn('status', [PharmacyOrderStatus::StoreAccepted, PharmacyOrderStatus::Dispensing])
                ->count(),
            'today_pos_orders' => (clone $baseQuery)->where('channel', PharmacyOrderChannel::Pos)->count(),
            'today_online_orders' => (clone $baseQuery)->where('channel', PharmacyOrderChannel::Online)->count(),
            'today_pos_revenue' => (float) (clone $baseQuery)
                ->where('channel', PharmacyOrderChannel::Pos)
                ->whereNotIn('status', $cancelled)
                ->sum('store_price'),
            'today_online_revenue' => (float) (clone $baseQuery)
                ->where('channel', PharmacyOrderChannel::Online)
                ->whereNotIn('status', $cancelled)
                ->sum('store_price'),
        ];
    }

    public function paginateRefundsForStore(PharmacyStore $store, array $params = []): LengthAwarePaginator
    {
        $perPage = min(max((int) ($params['per_page'] ?? 15), 1), 50);
        $page = max((int) ($params['page'] ?? 1), 1);

        return PharmacyRefundRequest::query()
            ->with(['order:id,order_no,pharmacy_store_id,status,total_price,created_at', 'user:id,name,mobile'])
            ->whereHas('order', fn ($q) => $q->where('pharmacy_store_id', $store->id))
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
    public function reportStats(PharmacyStore $store, string $from, string $to): array
    {
        $cancelled = $this->cancelledStatuses();
        $completed = [PharmacyOrderStatus::Delivered, PharmacyOrderStatus::Rated];

        $base = PharmacyOrder::query()
            ->where('pharmacy_store_id', $store->id)
            ->where('status', '!=', PharmacyOrderStatus::PendingPayment)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to);

        $totalOrders = (clone $base)->count();
        $cancelledOrders = (clone $base)->whereIn('status', $cancelled)->count();
        $completedOrders = (clone $base)->whereIn('status', $completed)->count();
        $revenue = (float) (clone $base)->whereNotIn('status', $cancelled)->sum('store_price');
        $posOrders = (clone $base)->where('channel', PharmacyOrderChannel::Pos)->count();
        $onlineOrders = (clone $base)->where('channel', PharmacyOrderChannel::Online)->count();
        $posRevenue = (float) (clone $base)
            ->where('channel', PharmacyOrderChannel::Pos)
            ->whereNotIn('status', $cancelled)
            ->sum('store_price');
        $onlineRevenue = (float) (clone $base)
            ->where('channel', PharmacyOrderChannel::Online)
            ->whereNotIn('status', $cancelled)
            ->sum('store_price');

        $avgOrderValue = $totalOrders > 0 ? round($revenue / max($totalOrders - $cancelledOrders, 1), 2) : 0;
        $cancellationRate = $totalOrders > 0 ? round(($cancelledOrders / $totalOrders) * 100, 1) : 0;

        $cancelledValues = array_map(fn ($status) => $status->value, $cancelled);

        $dailyTrend = PharmacyOrder::query()
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('SUM(CASE WHEN status NOT IN ('.implode(',', array_fill(0, count($cancelledValues), '?')).') THEN store_price ELSE 0 END) as revenue', $cancelledValues)
            ->where('pharmacy_store_id', $store->id)
            ->where('status', '!=', PharmacyOrderStatus::PendingPayment)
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
    public function topSellingItems(PharmacyStore $store, string $from, string $to, int $limit = 10): array
    {
        $cancelled = array_map(fn ($s) => $s->value, $this->cancelledStatuses());

        return PharmacyOrderItem::query()
            ->select('pharmacy_products.name')
            ->selectRaw('SUM(pharmacy_order_items.quantity) as total_qty')
            ->selectRaw('SUM(pharmacy_order_items.price) as total_revenue')
            ->join('pharmacy_orders', 'pharmacy_orders.id', '=', 'pharmacy_order_items.pharmacy_order_id')
            ->join('pharmacy_products', 'pharmacy_products.id', '=', 'pharmacy_order_items.pharmacy_product_id')
            ->where('pharmacy_orders.pharmacy_store_id', $store->id)
            ->whereNotIn('pharmacy_orders.status', $cancelled)
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to)
            ->groupBy('pharmacy_products.id', 'pharmacy_products.name')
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
    public function payoutSummary(PharmacyStore $store): array
    {
        return app(StorePayoutService::class)->summary($store);
    }

    /**
     * @return array<int, PharmacyOrderStatus>
     */
    private function cancelledStatuses(): array
    {
        return [
            PharmacyOrderStatus::CancelledByUser,
            PharmacyOrderStatus::CancelledByStore,
            PharmacyOrderStatus::CancelledByDriver,
            PharmacyOrderStatus::CancelledByAdmin,
            PharmacyOrderStatus::AutoCancelled,
        ];
    }

    private function storeOrdersQuery(PharmacyStore $store, array $params)
    {
        $query = PharmacyOrder::query()
            ->where('pharmacy_store_id', $store->id)
            ->where('status', '!=', PharmacyOrderStatus::PendingPayment);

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

    /** Generate a unique RX{ymd}{random} order number. */
    public static function generateOrderNo(): string
    {
        do {
            $orderNo = 'RX'.now()->format('ymd').strtoupper(Str::random(6));
        } while (PharmacyOrder::query()->where('order_no', $orderNo)->exists());

        return $orderNo;
    }
}
