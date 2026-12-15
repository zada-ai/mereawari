<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Admin\Zone;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodOrderCancellation;
use Modules\FoodDelivery\Models\FoodRefundRequest;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStorePayout;

/**
 * Admin-scoped food delivery report queries, filters, and row builders.
 */
class AdminReportsService
{
    public function __construct(
        private readonly DriverCodSettlementService $codSettlements,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalizeFilters(array $input): array
    {
        $period = $this->resolvePeriod($input);

        return [
            'preset' => $period['preset'],
            'date_from' => $period['from'],
            'date_to' => $period['to'],
            'store_id' => ! empty($input['store_id']) ? (int) $input['store_id'] : null,
            'zone_id' => ! empty($input['zone_id']) ? (int) $input['zone_id'] : null,
            'payment_method' => ! empty($input['payment_method']) ? (string) $input['payment_method'] : null,
            'status' => ! empty($input['status']) ? (string) $input['status'] : null,
            'channel' => ! empty($input['channel']) ? (string) $input['channel'] : null,
            'period' => $period,
        ];
    }

    /**
     * @return array{stores: list<array{id: int, name: string}>, zones: list<array{id: int, name: string}>}
     */
    public function filterOptions(): array
    {
        return [
            'stores' => FoodStore::query()
                ->where('approve', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (FoodStore $s) => ['id' => $s->id, 'name' => $s->name])
                ->all(),
            'zones' => Zone::query()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Zone $z) => ['id' => $z->id, 'name' => $z->name])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    public function ordersReport(array $filters, ?int $limit = 50): array
    {
        $from = $filters['date_from'];
        $to = $filters['date_to'];

        $query = $this->scopedOrders($filters)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->with([
                'store:id,name,zone_id',
                'store.zone:id,name',
                'user:id,name,mobile',
                'trip.driverDetail:id,name',
                'items:id,food_order_id',
            ])
            ->orderByDesc('food_orders.created_at');

        $total = (clone $query)->count();
        $orders = $limit !== null
            ? (clone $query)->limit($limit)->get()
            : $query->get();

        $rows = $orders->map(fn (FoodOrder $order) => $this->mapOrderRow($order))->all();

        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];
        $summaryQuery = $this->scopedOrders($filters)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to);

        return [
            'summary' => [
                'total_orders' => $total,
                'completed_orders' => (clone $summaryQuery)->whereIn('food_orders.status', $completed)->count(),
                'gmv' => round((float) (clone $summaryQuery)->whereIn('food_orders.status', $completed)->sum('food_orders.total_price'), 2),
                'commission' => round((float) (clone $summaryQuery)->whereIn('food_orders.status', $completed)->sum('food_orders.admin_commission_amount'), 2),
            ],
            'rows' => $rows,
            'total' => $total,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    public function financeReport(array $filters): array
    {
        $from = $filters['date_from'];
        $to = $filters['date_to'];
        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];

        $base = $this->scopedOrders($filters)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to);

        $completedBase = (clone $base)->whereIn('food_orders.status', $completed);

        $refundTotal = (float) FoodRefundRequest::query()
            ->where('status', 'approved')
            ->whereDate('processed_at', '>=', $from)
            ->whereDate('processed_at', '<=', $to)
            ->when($filters['store_id'], function ($q, $storeId) {
                $q->whereHas('order', fn ($oq) => $oq->where('food_store_id', $storeId));
            })
            ->sum('refund_amount');

        $summary = [
            'gmv' => round((float) $completedBase->sum('food_orders.total_price'), 2),
            'tax' => round((float) $completedBase->sum('food_orders.service_tax'), 2),
            'delivery_fee_total' => round((float) $completedBase->sum('food_orders.delivery_fee'), 2),
            'delivery_fee_platform' => round((float) $completedBase->sum('food_orders.delivery_fee_platform_amount'), 2),
            'delivery_fee_driver' => round((float) $completedBase->sum('food_orders.delivery_fee_driver_amount'), 2),
            'admin_commission' => round((float) $completedBase->sum('food_orders.admin_commission_amount'), 2),
            'promo_discount' => round((float) $completedBase->sum('food_orders.promo_discount_amount'), 2),
            'store_net_total' => round((float) $completedBase->sum('food_orders.store_net_amount'), 2),
            'refund_total' => round($refundTotal, 2),
            'net_platform_revenue' => round(
                (float) $completedBase->sum('food_orders.admin_commission_amount')
                + (float) $completedBase->sum('food_orders.delivery_fee_platform_amount')
                - $refundTotal,
                2
            ),
            'order_count' => (clone $completedBase)->count(),
        ];

        $dailyRows = $this->dailyTrendRows($filters, $from, $to);

        return [
            'summary' => $summary,
            'rows' => $dailyRows,
            'total' => count($dailyRows),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    public function storePerformanceReport(array $filters, ?int $limit = 50): array
    {
        $from = $filters['date_from'];
        $to = $filters['date_to'];
        $cancelled = $this->cancelledStatusValues();
        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];

        $query = $this->scopedOrders($filters)
            ->join('food_stores', 'food_stores.id', '=', 'food_orders.food_store_id')
            ->leftJoin('zones', 'zones.id', '=', 'food_stores.zone_id')
            ->leftJoin('food_store_owners', 'food_store_owners.user_id', '=', 'food_stores.user_id')
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->select('food_stores.id', 'food_stores.name', 'food_stores.rating')
            ->selectRaw("COALESCE(zones.name, 'Unassigned') as zone_name")
            ->selectRaw("COALESCE(food_store_owners.company_name, '-') as owner_name")
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw('SUM(CASE WHEN food_orders.status IN (?, ?) THEN 1 ELSE 0 END) as completed_orders', $completed)
            ->selectRaw(
                'SUM(CASE WHEN food_orders.status IN ('.implode(',', array_fill(0, count($cancelled), '?')).') THEN 1 ELSE 0 END) as cancelled_orders',
                $cancelled
            )
            ->selectRaw('SUM(CASE WHEN food_orders.status IN (?, ?) THEN food_orders.total_price ELSE 0 END) as gmv', $completed)
            ->selectRaw('SUM(CASE WHEN food_orders.status IN (?, ?) THEN food_orders.store_net_amount ELSE 0 END) as store_net', $completed)
            ->groupBy('food_stores.id', 'food_stores.name', 'food_stores.rating', 'zones.name', 'food_store_owners.company_name')
            ->orderByDesc('gmv');

        $all = $query->get();
        $rows = ($limit !== null ? $all->take($limit) : $all)->map(function ($row) {
            $total = max((int) $row->total_orders, 1);

            return [
                'store_name' => $row->name,
                'zone' => $row->zone_name,
                'owner' => $row->owner_name,
                'total_orders' => (int) $row->total_orders,
                'completed_orders' => (int) $row->completed_orders,
                'cancelled_orders' => (int) $row->cancelled_orders,
                'cancellation_rate' => round(((int) $row->cancelled_orders / $total) * 100, 1),
                'gmv' => round((float) $row->gmv, 2),
                'store_net' => round((float) $row->store_net, 2),
                'avg_order_value' => (int) $row->completed_orders > 0
                    ? round((float) $row->gmv / (int) $row->completed_orders, 2)
                    : 0,
                'rating' => $row->rating !== null ? round((float) $row->rating, 1) : null,
            ];
        })->values()->all();

        return [
            'summary' => [
                'store_count' => $all->count(),
                'total_orders' => (int) $all->sum('total_orders'),
                'total_gmv' => round((float) $all->sum('gmv'), 2),
            ],
            'rows' => $rows,
            'total' => $all->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    public function payoutsReport(array $filters, ?int $limit = 50): array
    {
        $from = $filters['date_from'];
        $to = $filters['date_to'];

        $query = FoodStorePayout::query()
            ->with('store:id,name')
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->when($filters['store_id'], fn ($q, $id) => $q->where('food_store_id', $id))
            ->when($filters['zone_id'], function ($q, $zoneId) {
                $storeIds = FoodStore::query()->where('zone_id', $zoneId)->pluck('id');
                $q->whereIn('food_store_id', $storeIds);
            })
            ->latest();

        $all = $query->get();
        $rows = ($limit !== null ? $all->take($limit) : $all)->map(fn (FoodStorePayout $p) => [
            'reference_no' => $p->reference_no,
            'store_name' => $p->store?->name,
            'period_from' => $p->period_from?->toDateString(),
            'period_to' => $p->period_to?->toDateString(),
            'order_count' => (int) $p->order_count,
            'amount' => round((float) $p->amount, 2),
            'status' => $p->status,
            'paid_at' => $p->paid_at?->toDateTimeString(),
            'created_at' => $p->created_at?->toDateTimeString(),
        ])->values()->all();

        $pendingAmount = round((float) FoodOrder::query()
            ->whereNotNull('settlement_finalized_at')
            ->whereNull('food_store_payout_id')
            ->whereIn('status', [FoodOrderStatus::Delivered, FoodOrderStatus::Rated])
            ->when($filters['store_id'], fn ($q, $id) => $q->where('food_store_id', $id))
            ->sum('store_net_amount'), 2);

        return [
            'summary' => [
                'batch_count' => $all->count(),
                'paid_amount' => round((float) $all->where('status', 'paid')->sum('amount'), 2),
                'pending_amount' => $pendingAmount,
                'pending_batches' => $all->where('status', 'pending')->count(),
            ],
            'rows' => $rows,
            'total' => $all->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    public function codReport(array $filters, string $subtype = 'pending', ?int $limit = 50): array
    {
        $rows = $this->codSettlements->reportRows(
            $subtype,
            $filters['date_from'] ?? '',
            $filters['date_to'] ?? '',
        );

        if ($limit !== null) {
            $rows = array_slice($rows, 0, $limit);
        }

        $outstanding = array_sum(array_column(
            $subtype === 'pending' ? $rows : $this->codSettlements->reportRows('pending', '', ''),
            'outstanding_amount'
        ));

        return [
            'summary' => [
                'row_count' => count($rows),
                'subtype' => $subtype,
                'total_outstanding' => round((float) $outstanding, 2),
            ],
            'rows' => $rows,
            'total' => count($rows),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    public function refundsReport(array $filters, string $subtype = 'refunds', ?int $limit = 50): array
    {
        $from = $filters['date_from'];
        $to = $filters['date_to'];

        if ($subtype === 'cancellations') {
            $query = FoodOrderCancellation::query()
                ->with(['order.store:id,name', 'reason:id,label,analytics_tag'])
                ->whereHas('order', function ($q) use ($filters, $from, $to) {
                    $q->whereDate('created_at', '>=', $from)
                        ->whereDate('created_at', '<=', $to);
                    if ($filters['store_id']) {
                        $q->where('food_store_id', $filters['store_id']);
                    }
                    if ($filters['zone_id']) {
                        $storeIds = FoodStore::query()->where('zone_id', $filters['zone_id'])->pluck('id');
                        $q->whereIn('food_store_id', $storeIds);
                    }
                })
                ->latest();

            $all = $query->get();
            $rows = ($limit !== null ? $all->take($limit) : $all)->map(fn (FoodOrderCancellation $c) => [
                'order_no' => $c->order?->order_no,
                'store_name' => $c->order?->store?->name,
                'stage' => $c->stage,
                'reason' => $c->reason?->label ?? $c->reason_text ?? $c->reason_code,
                'analytics_tag' => $c->reason?->analytics_tag ?? $c->reason_code,
                'cancelled_by' => $c->cancelled_by,
                'cancelled_at' => $c->order?->cancelled_at?->toDateTimeString(),
                'fee_charged' => round((float) $c->customer_fee, 2),
                'refund_amount' => round((float) $c->refund_amount, 2),
            ])->values()->all();

            return [
                'summary' => [
                    'cancellation_count' => $all->count(),
                    'total_fees' => round((float) $all->sum('customer_fee'), 2),
                    'total_refunds' => round((float) $all->sum('refund_amount'), 2),
                ],
                'rows' => $rows,
                'total' => $all->count(),
            ];
        }

        $query = FoodRefundRequest::query()
            ->with(['order.store:id,name', 'user:id,name'])
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->when($filters['store_id'], function ($q, $storeId) {
                $q->whereHas('order', fn ($oq) => $oq->where('food_store_id', $storeId));
            })
            ->when($filters['zone_id'], function ($q, $zoneId) {
                $storeIds = FoodStore::query()->where('zone_id', $zoneId)->pluck('id');
                $q->whereHas('order', fn ($oq) => $oq->whereIn('food_store_id', $storeIds));
            })
            ->latest();

        $all = $query->get();
        $rows = ($limit !== null ? $all->take($limit) : $all)->map(fn (FoodRefundRequest $r) => [
            'order_no' => $r->order?->order_no,
            'store_name' => $r->order?->store?->name,
            'user_name' => $r->user?->name,
            'original_amount' => round((float) $r->original_amount, 2),
            'cancellation_fee' => round((float) $r->cancellation_fee, 2),
            'refund_amount' => round((float) $r->refund_amount, 2),
            'gateway' => $r->gateway,
            'status' => $r->status,
            'processed_at' => $r->processed_at?->toDateTimeString(),
        ])->values()->all();

        return [
            'summary' => [
                'refund_count' => $all->count(),
                'pending_count' => $all->where('status', 'requested')->count(),
                'approved_total' => round((float) $all->where('status', 'approved')->sum('refund_amount'), 2),
            ],
            'rows' => $rows,
            'total' => $all->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>, total: int}
     */
    public function build(string $type, array $filters, ?int $limit = 50, string $subtype = ''): array
    {
        return match ($type) {
            'orders' => $this->ordersReport($filters, $limit),
            'finance' => $this->financeReport($filters),
            'stores' => $this->storePerformanceReport($filters, $limit),
            'payouts' => $this->payoutsReport($filters, $limit),
            'cod' => $this->codReport($filters, $subtype ?: 'pending', $limit),
            'refunds' => $this->refundsReport($filters, $subtype ?: 'refunds', $limit),
            default => ['summary' => [], 'rows' => [], 'total' => 0],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function mapOrderRow(FoodOrder $order): array
    {
        $status = $order->status instanceof FoodOrderStatus
            ? $order->status
            : FoodOrderStatus::tryFrom((string) $order->status);

        return [
            'order_no' => $order->order_no,
            'created_at' => $order->created_at?->toDateTimeString(),
            'store_name' => $order->store?->name,
            'zone' => $order->store?->zone?->name,
            'customer' => $order->user?->name ?? $order->customer_name,
            'status' => $status?->label() ?? (string) $order->status,
            'channel' => $order->order_channel?->value ?? (string) $order->order_channel,
            'payment_method' => $order->payment_method?->value ?? (string) $order->payment_method,
            'items_count' => $order->items?->count() ?? 0,
            'base_price' => round((float) $order->base_price, 2),
            'delivery_fee' => round((float) $order->delivery_fee, 2),
            'service_tax' => round((float) $order->service_tax, 2),
            'discount' => round((float) $order->discount, 2),
            'total_price' => round((float) $order->total_price, 2),
            'store_net_amount' => round((float) $order->store_net_amount, 2),
            'admin_commission_amount' => round((float) $order->admin_commission_amount, 2),
            'promo_discount' => round((float) $order->promo_discount_amount, 2),
            'driver_name' => $order->trip?->driverDetail?->name,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function dailyTrendRows(array $filters, string $from, string $to): array
    {
        $cancelled = $this->cancelledStatusValues();
        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];

        $rows = $this->scopedOrders($filters)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->selectRaw('DATE(food_orders.created_at) as day')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('SUM(CASE WHEN food_orders.status IN (?, ?) THEN food_orders.total_price ELSE 0 END) as gmv', $completed)
            ->selectRaw('SUM(CASE WHEN food_orders.status IN (?, ?) THEN food_orders.admin_commission_amount ELSE 0 END) as commission', $completed)
            ->selectRaw('SUM(CASE WHEN food_orders.status IN (?, ?) THEN food_orders.service_tax ELSE 0 END) as tax', $completed)
            ->selectRaw('SUM(CASE WHEN food_orders.status IN (?, ?) THEN food_orders.store_net_amount ELSE 0 END) as store_net', $completed)
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        return $rows->map(fn ($row) => [
            'day' => $row->day,
            'orders_count' => (int) $row->orders_count,
            'gmv' => round((float) $row->gmv, 2),
            'commission' => round((float) $row->commission, 2),
            'tax' => round((float) $row->tax, 2),
            'store_net' => round((float) $row->store_net, 2),
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{preset: string, from: string, to: string, label: string}
     */
    private function resolvePeriod(array $input): array
    {
        $preset = (string) ($input['preset'] ?? '7d');
        $today = Carbon::today();

        if ($preset === 'custom' && ! empty($input['date_from']) && ! empty($input['date_to'])) {
            $from = Carbon::parse($input['date_from'])->startOfDay();
            $to = Carbon::parse($input['date_to'])->endOfDay();
            if ($from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }

            return [
                'preset' => 'custom',
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'label' => $from->toDateString().' → '.$to->toDateString(),
            ];
        }

        return match ($preset) {
            'today' => [
                'preset' => 'today',
                'from' => $today->toDateString(),
                'to' => $today->toDateString(),
                'label' => 'Today',
            ],
            '30d' => [
                'preset' => '30d',
                'from' => $today->copy()->subDays(29)->toDateString(),
                'to' => $today->toDateString(),
                'label' => 'Last 30 days',
            ],
            'mtd' => [
                'preset' => 'mtd',
                'from' => $today->copy()->startOfMonth()->toDateString(),
                'to' => $today->toDateString(),
                'label' => 'Month to date',
            ],
            default => [
                'preset' => '7d',
                'from' => $today->copy()->subDays(6)->toDateString(),
                'to' => $today->toDateString(),
                'label' => 'Last 7 days',
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function scopedOrders(array $filters): Builder
    {
        $query = FoodOrder::query()->from('food_orders');
        $this->applyOrderFilters($query, $filters, 'food_orders', true);

        return $query;
    }

    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyOrderFilters(Builder $query, array $filters, string $ordersTable, bool $includeZone = true): void
    {
        if (! empty($filters['store_id'])) {
            $query->where($ordersTable.'.food_store_id', (int) $filters['store_id']);
        }

        if ($includeZone && ! empty($filters['zone_id'])) {
            $storeIds = FoodStore::query()->where('zone_id', (int) $filters['zone_id'])->pluck('id');
            $query->whereIn($ordersTable.'.food_store_id', $storeIds);
        }

        if (! empty($filters['payment_method'])) {
            $query->where($ordersTable.'.payment_method', $filters['payment_method']);
        }

        if (! empty($filters['status'])) {
            $query->where($ordersTable.'.status', $filters['status']);
        }

        if (! empty($filters['channel'])) {
            $query->where($ordersTable.'.order_channel', $filters['channel']);
        }
    }

    /**
     * @return list<string>
     */
    private function cancelledStatusValues(): array
    {
        return [
            FoodOrderStatus::CancelledByUser->value,
            FoodOrderStatus::CancelledByStore->value,
            FoodOrderStatus::CancelledByDriver->value,
            FoodOrderStatus::CancelledByAdmin->value,
            FoodOrderStatus::AutoCancelled->value,
            FoodOrderStatus::FailedDelivery->value,
        ];
    }
}
