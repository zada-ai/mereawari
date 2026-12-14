<?php

namespace Modules\Pharmacy\Services;

use App\Models\Admin\Zone;
use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Driver\Cod\DriverSettlement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Modules\Pharmacy\Enums\PharmacyOrderChannel;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyOrderCancellation;
use Modules\Pharmacy\Models\PharmacyOrderItem;
use Modules\Pharmacy\Models\PharmacyPrescription;
use Modules\Pharmacy\Models\PharmacyPromoCodeUsage;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStorePayout;

/**
 * Aggregates pharmacy KPIs, trends, and attention queues for the admin dashboard.
 * Mirrors FoodDelivery's AdminDashboardAnalyticsService; the driver COD ledger is
 * queried directly against the shared core tables (a driver has one cash balance
 * platform-wide) rather than depending on Food's module-scoped settlement service.
 */
class AdminDashboardAnalyticsService
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function build(array $input = []): array
    {
        $period = $this->resolvePeriod($input);
        $filters = [
            'preset' => $period['preset'],
            'date_from' => $period['from'],
            'date_to' => $period['to'],
            'store_id' => $input['store_id'] ?? null,
            'zone_id' => $input['zone_id'] ?? null,
            'payment_method' => $input['payment_method'] ?? null,
            'status' => $input['status'] ?? null,
            'channel' => $input['channel'] ?? null,
        ];

        $attention = $this->attentionMetrics();
        $health = $this->healthMetrics($filters, $period);

        return [
            'filters' => $filters,
            'period' => $period,
            'attention' => $attention,
            'health' => $health,
            'trends' => [
                'daily' => $this->dailyTrend($filters, $period['from'], $period['to']),
            ],
            'status_breakdown' => $this->statusBreakdown($filters, $period['from'], $period['to']),
            'open_orders_by_status' => $attention['open_orders_by_status'],
            'recent_orders' => $this->recentOrders($filters, 12),
            'payment_mix' => $this->paymentMix($filters, $period['from'], $period['to']),
            'channel_mix' => $this->channelMix($filters, $period['from'], $period['to']),
            'top_stores' => $this->topStores($filters, $period['from'], $period['to'], 8),
            'top_products' => $this->topProducts($filters, $period['from'], $period['to'], 8),
            'promo_effectiveness' => $this->promoEffectiveness($filters, $period['from'], $period['to'], 8),
            'peak_hours' => $this->peakHours($filters, $period['from'], $period['to']),
            'zones' => $this->zoneRankings($filters, $period['from'], $period['to'], 8),
            'customers' => $this->customerGrowth($filters, $period['from'], $period['to']),
            'cod' => $this->codStats(),
            'drivers' => $this->driverScorecard($filters, $period['from'], $period['to'], 8),
            'cancel_reasons' => $this->cancelReasonBreakdown($filters, $period['from'], $period['to']),
            'sla_latency' => [
                'available' => false,
                'message' => 'Accept/pick/pack latency needs per-status timestamps on orders (not stored yet).',
            ],
            'lifetime_completed' => PharmacyOrder::query()
                ->whereIn('status', [PharmacyOrderStatus::Delivered, PharmacyOrderStatus::Rated])
                ->count(),
            'filter_options' => $this->filterOptions(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{preset: string, from: string, to: string, prior_from: string, prior_to: string, label: string}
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
            $days = max(1, $from->diffInDays($to) + 1);
            $priorTo = $from->copy()->subDay()->endOfDay();
            $priorFrom = $priorTo->copy()->subDays($days - 1)->startOfDay();

            return [
                'preset' => 'custom',
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'prior_from' => $priorFrom->toDateString(),
                'prior_to' => $priorTo->toDateString(),
                'label' => $from->toDateString().' → '.$to->toDateString(),
            ];
        }

        return match ($preset) {
            'today' => [
                'preset' => 'today',
                'from' => $today->toDateString(),
                'to' => $today->toDateString(),
                'prior_from' => $today->copy()->subDay()->toDateString(),
                'prior_to' => $today->copy()->subDay()->toDateString(),
                'label' => 'Today',
            ],
            '30d' => [
                'preset' => '30d',
                'from' => $today->copy()->subDays(29)->toDateString(),
                'to' => $today->toDateString(),
                'prior_from' => $today->copy()->subDays(59)->toDateString(),
                'prior_to' => $today->copy()->subDays(30)->toDateString(),
                'label' => 'Last 30 days',
            ],
            'mtd' => [
                'preset' => 'mtd',
                'from' => $today->copy()->startOfMonth()->toDateString(),
                'to' => $today->toDateString(),
                'prior_from' => $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                'prior_to' => $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
                'label' => 'Month to date',
            ],
            default => [
                'preset' => '7d',
                'from' => $today->copy()->subDays(6)->toDateString(),
                'to' => $today->toDateString(),
                'prior_from' => $today->copy()->subDays(13)->toDateString(),
                'prior_to' => $today->copy()->subDays(7)->toDateString(),
                'label' => 'Last 7 days',
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function attentionMetrics(): array
    {
        $openStatuses = [
            PharmacyOrderStatus::Placed,
            PharmacyOrderStatus::AwaitingRxVerification,
            PharmacyOrderStatus::StoreAccepted,
            PharmacyOrderStatus::Dispensing,
            PharmacyOrderStatus::ReadyForPickup,
            PharmacyOrderStatus::DriverAssigned,
            PharmacyOrderStatus::PickedUp,
        ];

        $statusCounts = PharmacyOrder::query()
            ->whereIn('status', $openStatuses)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(function ($row) {
                $key = $row->status instanceof PharmacyOrderStatus
                    ? $row->status->value
                    : (string) $row->status;

                return [$key => (int) $row->aggregate];
            })
            ->all();

        $openOrdersByStatus = collect($openStatuses)->map(fn (PharmacyOrderStatus $status) => [
            'status' => $status->value,
            'label' => $status->label(),
            'count' => (int) ($statusCounts[$status->value] ?? 0),
        ])->values()->all();

        $unacceptedThresholdMins = max((int) (get_settings('pharmacy_order_auto_cancel_mins') ?: 15), 1);
        $unacceptedPlacedCount = PharmacyOrder::query()
            ->where('status', PharmacyOrderStatus::Placed)
            ->where('created_at', '<=', now()->subMinutes($unacceptedThresholdMins))
            ->count();

        // Pharmacy's analogue of Food's "Pending refunds" attention item: refunds here are
        // synchronous wallet credits with no pending/requested state to alert on (mirrors
        // Grocery's read-only-audit-trail refund design), so there's nothing meaningful to
        // surface for refunds specifically. Prescription review is the real actionable queue
        // this vertical has that Food doesn't.
        $pendingPrescriptions = PharmacyPrescription::query()->where('status', PharmacyPrescription::STATUS_PENDING)->count();

        $codOutstanding = \Schema::hasTable('driver_cod_balances')
            ? round((float) DriverCodBalance::query()->sum('outstanding_amount'), 2)
            : 0.0;
        $pendingSettlements = \Schema::hasTable('driver_settlements')
            ? DriverSettlement::query()->where('status', DriverSettlement::STATUS_PENDING)->count()
            : 0;
        $pendingStoreApprovals = PharmacyStore::query()
            ->where('approve', false)
            ->where('status', '!=', 'suspended')
            ->count();

        $pendingPayoutAmount = round((float) PharmacyOrder::query()
            ->whereNotNull('settlement_finalized_at')
            ->whereNull('pharmacy_store_payout_id')
            ->whereIn('status', [PharmacyOrderStatus::Delivered, PharmacyOrderStatus::Rated])
            ->sum('store_net_amount'), 2);

        $pendingPayoutBatches = PharmacyStorePayout::query()->where('status', 'pending')->count();

        $stuckUnpaidMins = max((int) (get_settings('pharmacy_payment_timeout_mins') ?: 20), 1);
        $stuckUnpaidCount = PharmacyOrder::query()
            ->where('status', PharmacyOrderStatus::PendingPayment)
            ->where('created_at', '<=', now()->subMinutes($stuckUnpaidMins))
            ->count();

        $items = array_values(array_filter([
            [
                'key' => 'unaccepted',
                'label' => 'Unaccepted orders (>'.$unacceptedThresholdMins.' min)',
                'count' => $unacceptedPlacedCount,
                'href' => '/pharmacy-delivery/admin/orders',
                'severity' => 'danger',
            ],
            [
                'key' => 'prescriptions',
                'label' => 'Prescriptions awaiting review',
                'count' => $pendingPrescriptions,
                'href' => '/pharmacy-delivery/admin/prescriptions',
                'severity' => 'danger',
            ],
            [
                'key' => 'cod',
                'label' => 'COD settlement requests',
                'count' => $pendingSettlements,
                'href' => '/food-delivery/admin/cod-settlements',
                'severity' => 'warning',
            ],
            [
                'key' => 'stores',
                'label' => 'Pending store approvals',
                'count' => $pendingStoreApprovals,
                'href' => '/pharmacy-delivery/admin/pending-stores',
                'severity' => 'info',
            ],
            [
                'key' => 'payouts',
                'label' => 'Pending payout batches',
                'count' => $pendingPayoutBatches,
                'href' => '/pharmacy-delivery/admin/payouts',
                'severity' => 'info',
            ],
            [
                'key' => 'unpaid',
                'label' => 'Stuck unpaid checkouts',
                'count' => $stuckUnpaidCount,
                'href' => '/pharmacy-delivery/admin/orders',
                'severity' => 'secondary',
            ],
        ], fn (array $row) => $row['count'] > 0));

        return [
            'open_orders_total' => array_sum(array_column($openOrdersByStatus, 'count')),
            'open_orders_by_status' => $openOrdersByStatus,
            'unaccepted_placed_count' => $unacceptedPlacedCount,
            'unaccepted_threshold_mins' => $unacceptedThresholdMins,
            'pending_prescriptions_count' => $pendingPrescriptions,
            'cod_outstanding_sum' => $codOutstanding,
            'pending_settlement_requests' => $pendingSettlements,
            'pending_store_approvals' => $pendingStoreApprovals,
            'pending_payout_amount' => $pendingPayoutAmount,
            'pending_payout_batches' => $pendingPayoutBatches,
            'stuck_unpaid_count' => $stuckUnpaidCount,
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>
     */
    private function healthMetrics(array $filters, array $period): array
    {
        $today = Carbon::today()->toDateString();
        $yesterday = Carbon::yesterday()->toDateString();
        $completed = [PharmacyOrderStatus::Delivered->value, PharmacyOrderStatus::Rated->value];

        $todayOrders = $this->scopedOrders($filters)
            ->whereDate('pharmacy_orders.created_at', $today)
            ->where('pharmacy_orders.status', '!=', PharmacyOrderStatus::PendingPayment)
            ->count();
        $yesterdayOrders = $this->scopedOrders($filters)
            ->whereDate('pharmacy_orders.created_at', $yesterday)
            ->where('pharmacy_orders.status', '!=', PharmacyOrderStatus::PendingPayment)
            ->count();

        $todayGmv = (float) $this->scopedOrders($filters)
            ->whereDate('pharmacy_orders.created_at', $today)
            ->whereIn('pharmacy_orders.status', $completed)
            ->sum('pharmacy_orders.total_price');
        $yesterdayGmv = (float) $this->scopedOrders($filters)
            ->whereDate('pharmacy_orders.created_at', $yesterday)
            ->whereIn('pharmacy_orders.status', $completed)
            ->sum('pharmacy_orders.total_price');

        $completedToday = $this->scopedOrders($filters)
            ->whereDate('pharmacy_orders.created_at', $today)
            ->whereIn('pharmacy_orders.status', $completed)
            ->count();

        $periodStats = $this->periodRollup($filters, $period['from'], $period['to']);
        $priorStats = $this->periodRollup($filters, $period['prior_from'], $period['prior_to']);

        $approved = PharmacyStore::query()->where('approve', true)->count();
        $active = PharmacyStore::query()->where('approve', true)->where('active', true)->count();
        $openNow = PharmacyStore::query()->where('approve', true)->where('active', true)->where('is_open', true)->count();

        return [
            'today_orders' => $todayOrders,
            'today_orders_prior' => $yesterdayOrders,
            'today_gmv' => round($todayGmv, 2),
            'today_gmv_prior' => round($yesterdayGmv, 2),
            'completed_today' => $completedToday,
            'active_stores' => $active,
            'approved_stores' => $approved,
            'open_now_stores' => $openNow,
            'period_orders' => $periodStats['orders'],
            'period_orders_prior' => $priorStats['orders'],
            'period_gmv' => $periodStats['gmv'],
            'period_gmv_prior' => $priorStats['gmv'],
            'period_store_gmv' => $periodStats['store_gmv'],
            'period_commission' => $periodStats['commission'],
            'period_commission_prior' => $priorStats['commission'],
            'cancellation_rate' => $periodStats['cancellation_rate'],
            'cancellation_rate_prior' => $priorStats['cancellation_rate'],
            'aov' => $periodStats['aov'],
            'promo_discount_total' => $periodStats['promo_discount'],
            'completed_period' => $periodStats['completed'],
            'cancelled_period' => $periodStats['cancelled'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{orders: int, completed: int, cancelled: int, gmv: float, store_gmv: float, commission: float, aov: float, cancellation_rate: float, promo_discount: float}
     */
    private function periodRollup(array $filters, string $from, string $to): array
    {
        $cancelled = $this->cancelledStatusValues();
        $completed = [PharmacyOrderStatus::Delivered->value, PharmacyOrderStatus::Rated->value];

        $base = $this->scopedOrders($filters)
            ->where('pharmacy_orders.status', '!=', PharmacyOrderStatus::PendingPayment)
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to);

        $orders = (clone $base)->count();
        $cancelledCount = (clone $base)->whereIn('pharmacy_orders.status', $cancelled)->count();
        $completedCount = (clone $base)->whereIn('pharmacy_orders.status', $completed)->count();
        $gmv = (float) (clone $base)->whereIn('pharmacy_orders.status', $completed)->sum('pharmacy_orders.total_price');
        $storeGmv = (float) (clone $base)->whereNotIn('pharmacy_orders.status', $cancelled)->sum('pharmacy_orders.store_price');
        $commission = (float) (clone $base)->whereIn('pharmacy_orders.status', $completed)->sum('pharmacy_orders.admin_commission_amount');
        $promo = (float) (clone $base)->whereIn('pharmacy_orders.status', $completed)->sum('pharmacy_orders.promo_discount_amount');
        $den = max($completedCount, 1);

        return [
            'orders' => $orders,
            'completed' => $completedCount,
            'cancelled' => $cancelledCount,
            'gmv' => round($gmv, 2),
            'store_gmv' => round($storeGmv, 2),
            'commission' => round($commission, 2),
            'aov' => round($gmv / $den, 2),
            'cancellation_rate' => $orders > 0 ? round(($cancelledCount / $orders) * 100, 1) : 0.0,
            'promo_discount' => round($promo, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{day: string, orders_count: int, gmv: float, store_gmv: float}>
     */
    private function dailyTrend(array $filters, string $from, string $to): array
    {
        $cancelled = $this->cancelledStatusValues();
        $completed = [PharmacyOrderStatus::Delivered->value, PharmacyOrderStatus::Rated->value];

        $rows = $this->scopedOrders($filters)
            ->where('pharmacy_orders.status', '!=', PharmacyOrderStatus::PendingPayment)
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to)
            ->selectRaw('DATE(pharmacy_orders.created_at) as day')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('SUM(CASE WHEN pharmacy_orders.status IN (?, ?) THEN pharmacy_orders.total_price ELSE 0 END) as gmv', $completed)
            ->selectRaw(
                'SUM(CASE WHEN pharmacy_orders.status NOT IN ('.implode(',', array_fill(0, count($cancelled), '?')).') THEN pharmacy_orders.store_price ELSE 0 END) as store_gmv',
                $cancelled
            )
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        $byDay = $rows->keyBy('day');
        $cursor = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();
        $out = [];
        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();
            $row = $byDay->get($key);
            $out[] = [
                'day' => $key,
                'orders_count' => (int) ($row->orders_count ?? 0),
                'gmv' => round((float) ($row->gmv ?? 0), 2),
                'store_gmv' => round((float) ($row->store_gmv ?? 0), 2),
            ];
            $cursor->addDay();
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{status: string, label: string, count: int}>
     */
    private function statusBreakdown(array $filters, string $from, string $to): array
    {
        $rows = $this->scopedOrders($filters)
            ->where('pharmacy_orders.status', '!=', PharmacyOrderStatus::PendingPayment)
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to)
            ->selectRaw('pharmacy_orders.status as status, COUNT(*) as aggregate')
            ->groupBy('pharmacy_orders.status')
            ->get();

        return $rows->map(function ($row) {
            $status = $row->status instanceof PharmacyOrderStatus
                ? $row->status
                : PharmacyOrderStatus::tryFrom((string) $row->status);

            return [
                'status' => $status?->value ?? (string) $row->status,
                'label' => $status?->label() ?? (string) $row->status,
                'count' => (int) $row->aggregate,
            ];
        })->sortByDesc('count')->values()->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function recentOrders(array $filters, int $limit): array
    {
        return $this->scopedOrders($filters)
            ->with(['store:id,name', 'user:id,name'])
            ->orderByDesc('pharmacy_orders.created_at')
            ->limit($limit)
            ->get([
                'pharmacy_orders.id',
                'pharmacy_orders.order_no',
                'pharmacy_orders.pharmacy_store_id',
                'pharmacy_orders.user_id',
                'pharmacy_orders.status',
                'pharmacy_orders.total_price',
                'pharmacy_orders.created_at',
                'pharmacy_orders.payment_method',
            ])
            ->map(function (PharmacyOrder $order) {
                $status = $order->status instanceof PharmacyOrderStatus
                    ? $order->status
                    : PharmacyOrderStatus::tryFrom((string) $order->status);

                return [
                    'id' => $order->id,
                    'order_no' => $order->order_no,
                    'store_name' => $order->store?->name,
                    'customer_name' => $order->user?->name,
                    'status' => $status?->value ?? (string) $order->status,
                    'status_label' => $status?->label() ?? (string) $order->status,
                    'total_price' => round((float) $order->total_price, 2),
                    'created_at' => optional($order->created_at)?->toIso8601String(),
                    'payment_method' => $order->payment_method instanceof \BackedEnum
                        ? $order->payment_method->value
                        : $order->payment_method,
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{key: string, label: string, count: int}>
     */
    private function paymentMix(array $filters, string $from, string $to): array
    {
        $completed = [PharmacyOrderStatus::Delivered->value, PharmacyOrderStatus::Rated->value];

        return $this->scopedOrders($filters)
            ->whereIn('pharmacy_orders.status', $completed)
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to)
            ->selectRaw("COALESCE(pharmacy_orders.payment_method, 'unknown') as pay_key")
            ->selectRaw('COUNT(*) as aggregate')
            ->groupBy('pay_key')
            ->get()
            ->map(fn ($row) => [
                'key' => (string) $row->pay_key,
                'label' => $this->paymentLabel((string) $row->pay_key),
                'count' => (int) $row->aggregate,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{key: string, label: string, count: int, store_gmv: float}>
     */
    private function channelMix(array $filters, string $from, string $to): array
    {
        $cancelled = $this->cancelledStatusValues();

        return $this->scopedOrders($filters)
            ->where('pharmacy_orders.status', '!=', PharmacyOrderStatus::PendingPayment)
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to)
            ->selectRaw('pharmacy_orders.channel as channel')
            ->selectRaw('COUNT(*) as aggregate')
            ->selectRaw(
                'SUM(CASE WHEN pharmacy_orders.status NOT IN ('.implode(',', array_fill(0, count($cancelled), '?')).') THEN pharmacy_orders.store_price ELSE 0 END) as store_gmv',
                $cancelled
            )
            ->groupBy('pharmacy_orders.channel')
            ->get()
            ->map(function ($row) {
                $channel = $row->channel instanceof PharmacyOrderChannel
                    ? $row->channel->value
                    : (string) $row->channel;

                return [
                    'key' => $channel,
                    'label' => $channel === PharmacyOrderChannel::Pos->value ? 'POS' : 'Online',
                    'count' => (int) $row->aggregate,
                    'store_gmv' => round((float) $row->store_gmv, 2),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function topStores(array $filters, string $from, string $to, int $limit): array
    {
        $cancelled = $this->cancelledStatusValues();
        $completed = [PharmacyOrderStatus::Delivered->value, PharmacyOrderStatus::Rated->value];

        return $this->scopedOrders($filters)
            ->join('pharmacy_stores', 'pharmacy_stores.id', '=', 'pharmacy_orders.pharmacy_store_id')
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to)
            ->where('pharmacy_orders.status', '!=', PharmacyOrderStatus::PendingPayment)
            ->select('pharmacy_stores.id', 'pharmacy_stores.name', 'pharmacy_stores.rating')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('SUM(CASE WHEN pharmacy_orders.status IN (?, ?) THEN 1 ELSE 0 END) as completed_count', $completed)
            ->selectRaw(
                'SUM(CASE WHEN pharmacy_orders.status NOT IN ('.implode(',', array_fill(0, count($cancelled), '?')).') THEN pharmacy_orders.store_price ELSE 0 END) as store_gmv',
                $cancelled
            )
            ->selectRaw(
                'SUM(CASE WHEN pharmacy_orders.status IN ('.implode(',', array_fill(0, count($cancelled), '?')).') THEN 1 ELSE 0 END) as cancelled_count',
                $cancelled
            )
            ->groupBy('pharmacy_stores.id', 'pharmacy_stores.name', 'pharmacy_stores.rating')
            ->orderByDesc('store_gmv')
            ->limit($limit)
            ->get()
            ->map(function ($row) {
                $orders = max((int) $row->orders_count, 1);

                return [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'orders_count' => (int) $row->orders_count,
                    'completed_count' => (int) $row->completed_count,
                    'store_gmv' => round((float) $row->store_gmv, 2),
                    'cancel_rate' => round(((int) $row->cancelled_count / $orders) * 100, 1),
                    'rating' => $row->rating !== null ? round((float) $row->rating, 1) : null,
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{name: string, quantity: int, revenue: float}>
     */
    private function topProducts(array $filters, string $from, string $to, int $limit): array
    {
        $cancelled = $this->cancelledStatusValues();

        $query = PharmacyOrderItem::query()
            ->select('pharmacy_products.name')
            ->selectRaw('SUM(pharmacy_order_items.quantity) as total_qty')
            ->selectRaw('SUM(pharmacy_order_items.price) as total_revenue')
            ->join('pharmacy_orders', 'pharmacy_orders.id', '=', 'pharmacy_order_items.pharmacy_order_id')
            ->join('pharmacy_products', 'pharmacy_products.id', '=', 'pharmacy_order_items.pharmacy_product_id')
            ->whereNotIn('pharmacy_orders.status', $cancelled)
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to);

        $this->applyOrderFilters($query, $filters, 'pharmacy_orders');

        return $query
            ->groupBy('pharmacy_products.id', 'pharmacy_products.name')
            ->orderByDesc('total_qty')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'quantity' => (int) $row->total_qty,
                'revenue' => round((float) $row->total_revenue, 2),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{code: string, uses: int, discount_total: float}>
     */
    private function promoEffectiveness(array $filters, string $from, string $to, int $limit): array
    {
        $query = PharmacyPromoCodeUsage::query()
            ->join('pharmacy_promo_codes', 'pharmacy_promo_codes.id', '=', 'pharmacy_promo_code_usages.promo_code_id')
            ->leftJoin('pharmacy_orders', 'pharmacy_orders.id', '=', 'pharmacy_promo_code_usages.pharmacy_order_id')
            ->whereDate('pharmacy_promo_code_usages.created_at', '>=', $from)
            ->whereDate('pharmacy_promo_code_usages.created_at', '<=', $to);

        if (! empty($filters['store_id'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('pharmacy_promo_codes.store_id', (int) $filters['store_id'])
                    ->orWhere('pharmacy_orders.pharmacy_store_id', (int) $filters['store_id']);
            });
        }

        return $query
            ->selectRaw('pharmacy_promo_codes.code as code')
            ->selectRaw('COUNT(*) as uses')
            ->selectRaw('SUM(pharmacy_promo_code_usages.discount_applied) as discount_total')
            ->groupBy('pharmacy_promo_codes.id', 'pharmacy_promo_codes.code')
            ->orderByDesc('uses')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'code' => $row->code,
                'uses' => (int) $row->uses,
                'discount_total' => round((float) $row->discount_total, 2),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{hour: int, label: string, orders_count: int}>
     */
    private function peakHours(array $filters, string $from, string $to): array
    {
        $rows = $this->scopedOrders($filters)
            ->where('pharmacy_orders.status', '!=', PharmacyOrderStatus::PendingPayment)
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to)
            ->selectRaw('HOUR(pharmacy_orders.created_at) as hour_num')
            ->selectRaw('COUNT(*) as aggregate')
            ->groupBy('hour_num')
            ->pluck('aggregate', 'hour_num');

        $out = [];
        for ($h = 0; $h < 24; $h++) {
            $out[] = [
                'hour' => $h,
                'label' => sprintf('%02d:00', $h),
                'orders_count' => (int) ($rows[$h] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function zoneRankings(array $filters, string $from, string $to, int $limit): array
    {
        $completed = [PharmacyOrderStatus::Delivered->value, PharmacyOrderStatus::Rated->value];

        return $this->scopedOrders($filters)
            ->join('pharmacy_stores', 'pharmacy_stores.id', '=', 'pharmacy_orders.pharmacy_store_id')
            ->leftJoin('zones', 'zones.id', '=', 'pharmacy_stores.zone_id')
            ->whereIn('pharmacy_orders.status', $completed)
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to)
            ->selectRaw('pharmacy_stores.zone_id as zone_id')
            ->selectRaw("COALESCE(zones.name, 'Unassigned') as zone_name")
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('SUM(pharmacy_orders.total_price) as gmv')
            ->groupBy('pharmacy_stores.zone_id', 'zones.name')
            ->orderByDesc('gmv')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'zone_id' => $row->zone_id ? (int) $row->zone_id : null,
                'name' => $row->zone_name,
                'orders_count' => (int) $row->orders_count,
                'gmv' => round((float) $row->gmv, 2),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{new: int, returning: int}
     */
    private function customerGrowth(array $filters, string $from, string $to): array
    {
        $periodUsers = $this->scopedOrders($filters)
            ->where('pharmacy_orders.status', '!=', PharmacyOrderStatus::PendingPayment)
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to)
            ->whereNotNull('pharmacy_orders.user_id')
            ->distinct()
            ->pluck('pharmacy_orders.user_id');

        if ($periodUsers->isEmpty()) {
            return ['new' => 0, 'returning' => 0];
        }

        $firstOrders = PharmacyOrder::query()
            ->selectRaw('user_id, MIN(created_at) as first_at')
            ->whereIn('user_id', $periodUsers)
            ->where('status', '!=', PharmacyOrderStatus::PendingPayment)
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $new = 0;
        $returning = 0;
        $fromTs = Carbon::parse($from)->startOfDay();
        $toTs = Carbon::parse($to)->endOfDay();

        foreach ($periodUsers as $userId) {
            $first = optional($firstOrders->get($userId))->first_at;
            if (! $first) {
                continue;
            }
            $firstAt = Carbon::parse($first);
            if ($firstAt->gte($fromTs) && $firstAt->lte($toTs)) {
                $new++;
            } else {
                $returning++;
            }
        }

        return ['new' => $new, 'returning' => $returning];
    }

    /**
     * @return array<string, mixed>
     */
    private function codStats(): array
    {
        if (! \Schema::hasTable('driver_cod_balances')) {
            return [
                'total_pending' => 0,
                'total_remitted' => 0,
                'drivers_with_outstanding' => 0,
                'overdue_drivers' => 0,
                'pending_settlement_requests' => 0,
                'blocked_drivers' => 0,
                'currency_symbol' => get_settings('currency_symbol') ?: '₹',
            ];
        }

        $limit = (float) (get_settings('food_cod_outstanding_limit') ?: 0);

        return [
            'total_pending' => round((float) DriverCodBalance::query()->sum('outstanding_amount'), 2),
            'total_remitted' => round((float) DriverCodBalance::query()->sum('lifetime_remitted'), 2),
            'drivers_with_outstanding' => DriverCodBalance::query()->where('outstanding_amount', '>', 0)->count(),
            'overdue_drivers' => DriverCodBalance::query()
                ->where('outstanding_amount', '>', 0)
                ->when($limit > 0, fn ($q) => $q->where('outstanding_amount', '>=', $limit * 0.5))
                ->where(function ($q) {
                    $q->whereNull('last_settlement_at')
                        ->orWhere('last_settlement_at', '<', now()->subDays(7));
                })
                ->count(),
            'pending_settlement_requests' => \Schema::hasTable('driver_settlements')
                ? DriverSettlement::query()->where('status', DriverSettlement::STATUS_PENDING)->count()
                : 0,
            'blocked_drivers' => DriverCodBalance::query()->whereNotNull('cod_blocked_at')->count(),
            'currency_symbol' => get_settings('currency_symbol') ?: '₹',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function driverScorecard(array $filters, string $from, string $to, int $limit): array
    {
        if (! \Schema::hasTable('requests')) {
            return [];
        }

        $completed = [PharmacyOrderStatus::Delivered->value, PharmacyOrderStatus::Rated->value];

        $query = $this->scopedOrders($filters)
            ->join('requests', 'requests.id', '=', 'pharmacy_orders.request_id')
            ->leftJoin('drivers', 'drivers.id', '=', 'requests.driver_id')
            ->leftJoin('users', 'users.id', '=', 'drivers.user_id')
            ->whereIn('pharmacy_orders.status', $completed)
            ->whereNotNull('requests.driver_id')
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to)
            ->selectRaw('requests.driver_id as driver_id')
            ->selectRaw("COALESCE(NULLIF(drivers.name, ''), users.name, CONCAT('Driver #', requests.driver_id)) as driver_name")
            ->selectRaw('COUNT(*) as deliveries')
            ->selectRaw('SUM(pharmacy_orders.total_price) as gmv')
            ->selectRaw('SUM(COALESCE(pharmacy_orders.delivery_fee_driver_amount, 0)) as driver_fee')
            ->groupBy('requests.driver_id', 'drivers.name', 'users.name')
            ->orderByDesc('deliveries')
            ->limit($limit);

        return $query->get()->map(fn ($row) => [
            'driver_id' => (int) $row->driver_id,
            'name' => $row->driver_name,
            'deliveries' => (int) $row->deliveries,
            'gmv' => round((float) $row->gmv, 2),
            'driver_fee' => round((float) $row->driver_fee, 2),
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{tag: string, label: string, count: int}>
     */
    private function cancelReasonBreakdown(array $filters, string $from, string $to): array
    {
        if (! \Schema::hasTable('pharmacy_order_cancellations')) {
            return [];
        }

        $query = PharmacyOrderCancellation::query()
            ->from('pharmacy_order_cancellations')
            ->join('pharmacy_orders', 'pharmacy_orders.id', '=', 'pharmacy_order_cancellations.pharmacy_order_id')
            ->leftJoin('pharmacy_cancellation_reasons', 'pharmacy_cancellation_reasons.id', '=', 'pharmacy_order_cancellations.reason_id')
            ->whereDate('pharmacy_orders.created_at', '>=', $from)
            ->whereDate('pharmacy_orders.created_at', '<=', $to);

        $this->applyOrderFilters($query, $filters, 'pharmacy_orders');

        return $query
            ->selectRaw("COALESCE(pharmacy_cancellation_reasons.analytics_tag, pharmacy_order_cancellations.reason_code, pharmacy_order_cancellations.cancelled_by, 'unknown') as tag")
            ->selectRaw("COALESCE(pharmacy_cancellation_reasons.label, pharmacy_order_cancellations.reason_text, pharmacy_order_cancellations.reason_code, 'Other') as label")
            ->selectRaw('COUNT(*) as aggregate')
            ->groupBy('tag', 'label')
            ->orderByDesc('aggregate')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'tag' => (string) $row->tag,
                'label' => (string) $row->label,
                'count' => (int) $row->aggregate,
            ])
            ->all();
    }

    /**
     * @return array{stores: list<array{id: int, name: string}>, zones: list<array{id: int, name: string}>}
     */
    private function filterOptions(): array
    {
        return [
            'stores' => PharmacyStore::query()
                ->where('approve', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (PharmacyStore $s) => ['id' => $s->id, 'name' => $s->name])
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
     */
    private function scopedOrders(array $filters): Builder
    {
        $query = PharmacyOrder::query()->from('pharmacy_orders');
        $this->applyOrderFilters($query, $filters, 'pharmacy_orders', true);

        return $query;
    }

    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyOrderFilters(Builder $query, array $filters, string $ordersTable, bool $includeZone = true): void
    {
        if (! empty($filters['store_id'])) {
            $query->where($ordersTable.'.pharmacy_store_id', (int) $filters['store_id']);
        }

        if ($includeZone && ! empty($filters['zone_id'])) {
            $storeIds = PharmacyStore::query()->where('zone_id', (int) $filters['zone_id'])->pluck('id');
            $query->whereIn($ordersTable.'.pharmacy_store_id', $storeIds);
        }

        if (! empty($filters['payment_method'])) {
            $query->where($ordersTable.'.payment_method', $filters['payment_method']);
        }

        if (! empty($filters['status'])) {
            $query->where($ordersTable.'.status', $filters['status']);
        }

        if (! empty($filters['channel'])) {
            $query->where($ordersTable.'.channel', $filters['channel']);
        }
    }

    /**
     * @return list<string>
     */
    private function cancelledStatusValues(): array
    {
        return [
            PharmacyOrderStatus::CancelledByUser->value,
            PharmacyOrderStatus::CancelledByStore->value,
            PharmacyOrderStatus::CancelledByDriver->value,
            PharmacyOrderStatus::CancelledByAdmin->value,
            PharmacyOrderStatus::AutoCancelled->value,
            PharmacyOrderStatus::FailedDelivery->value,
        ];
    }

    private function paymentLabel(string $key): string
    {
        return match (strtolower($key)) {
            'cash' => 'Cash',
            'wallet' => 'Wallet',
            default => ucfirst($key),
        };
    }
}
