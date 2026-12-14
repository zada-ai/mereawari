<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Admin\Zone;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\FoodDelivery\Enums\FoodOrderChannel;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodOrderCancellation;
use Modules\FoodDelivery\Models\FoodOrderItem;
use Modules\FoodDelivery\Models\FoodPromoCodeUsage;
use Modules\FoodDelivery\Models\FoodRefundRequest;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStorePayout;

/**
 * Aggregates food-delivery KPIs, trends, and attention queues for the admin dashboard.
 */
class AdminDashboardAnalyticsService
{
    /**
     * AdminDashboardAnalyticsService constructor.
     *
     * @param  DriverCodSettlementService  $codSettlements
     */
    public function __construct(
        private readonly DriverCodSettlementService $codSettlements,
    ) {}

    /**
     * Build the full admin dashboard analytics payload for the given filters / period.
     *
     * @param  array{
     *     preset?: string,
     *     date_from?: string|null,
     *     date_to?: string|null,
     *     store_id?: int|null,
     *     zone_id?: int|null,
     *     payment_method?: string|null,
     *     status?: string|null,
     *     channel?: string|null
     * }  $input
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
        $cod = \Schema::hasTable('driver_cod_balances')
            ? $this->codSettlements->adminDashboardStats()
            : [
                'total_cod_collected' => 0,
                'total_pending' => 0,
                'total_remitted' => 0,
                'drivers_with_outstanding' => 0,
                'overdue_drivers' => 0,
                'blocked_drivers' => 0,
                'pending_settlement_requests' => 0,
                'outstanding_limit' => 0,
                'cod_store_float' => 0,
                'currency_symbol' => get_settings('currency_symbol') ?: '₹',
            ];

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
            'top_restaurants' => $this->topRestaurants($filters, $period['from'], $period['to'], 8),
            'top_items' => $this->topItems($filters, $period['from'], $period['to'], 8),
            'peak_hours' => $this->peakHours($filters, $period['from'], $period['to']),
            'zones' => $this->zoneRankings($filters, $period['from'], $period['to'], 8),
            'customers' => $this->customerGrowth($filters, $period['from'], $period['to']),
            'cod' => [
                'total_pending' => $cod['total_pending'],
                'total_remitted' => $cod['total_remitted'],
                'drivers_with_outstanding' => $cod['drivers_with_outstanding'],
                'overdue_drivers' => $cod['overdue_drivers'],
                'pending_settlement_requests' => $cod['pending_settlement_requests'],
                'blocked_drivers' => $cod['blocked_drivers'],
                'currency_symbol' => $cod['currency_symbol'] ?: '₹',
            ],
            'drivers' => $this->driverScorecard($filters, $period['from'], $period['to'], 8),
            'cancel_reasons' => $this->cancelReasonBreakdown($filters, $period['from'], $period['to']),
            'promo_effectiveness' => $this->promoEffectiveness($filters, $period['from'], $period['to'], 8),
            'sla_latency' => [
                'available' => false,
                'message' => 'Accept/prep/pickup latency needs per-status timestamps on orders (not stored yet).',
            ],
            'lifetime_completed' => FoodOrder::query()
                ->whereIn('status', [FoodOrderStatus::Delivered, FoodOrderStatus::Rated])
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
            FoodOrderStatus::Placed,
            FoodOrderStatus::StoreAccepted,
            FoodOrderStatus::Preparing,
            FoodOrderStatus::ReadyForPickup,
            FoodOrderStatus::DriverAssigned,
            FoodOrderStatus::PickedUp,
        ];

        $statusCounts = FoodOrder::query()
            ->whereIn('status', $openStatuses)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(function ($row) {
                $key = $row->status instanceof FoodOrderStatus
                    ? $row->status->value
                    : (string) $row->status;

                return [$key => (int) $row->aggregate];
            })
            ->all();

        $openOrdersByStatus = collect($openStatuses)->map(fn (FoodOrderStatus $status) => [
            'status' => $status->value,
            'label' => $status->label(),
            'count' => (int) ($statusCounts[$status->value] ?? 0),
        ])->values()->all();

        $unacceptedThresholdMins = max((int) (get_settings('food_order_auto_cancel_mins') ?: 15), 1);
        $unacceptedPlacedCount = FoodOrder::query()
            ->where('status', FoodOrderStatus::Placed)
            ->where('created_at', '<=', now()->subMinutes($unacceptedThresholdMins))
            ->count();

        $pendingRefunds = FoodRefundRequest::query()->where('status', 'requested')->count();
        $codOutstanding = \Schema::hasTable('driver_cod_balances')
            ? round((float) DB::table('driver_cod_balances')->sum('outstanding_amount'), 2)
            : 0.0;
        $pendingSettlements = \Schema::hasTable('driver_settlements')
            ? (int) DB::table('driver_settlements')->where('status', 'pending')->count()
            : 0;
        $pendingStoreApprovals = FoodStore::query()
            ->where('approve', false)
            ->where('status', '!=', 'suspended')
            ->count();

        $pendingPayoutAmount = round((float) FoodOrder::query()
            ->whereNotNull('settlement_finalized_at')
            ->whereNull('food_store_payout_id')
            ->whereIn('status', [FoodOrderStatus::Delivered, FoodOrderStatus::Rated])
            ->sum('store_net_amount'), 2);

        $pendingPayoutBatches = FoodStorePayout::query()->where('status', 'pending')->count();

        $stuckUnpaidMins = max((int) (get_settings('food_unpaid_cancel_mins') ?: get_settings('food_payment_timeout_mins') ?: 20), 1);
        $stuckUnpaidCount = FoodOrder::query()
            ->where('status', FoodOrderStatus::PendingPayment)
            ->where('created_at', '<=', now()->subMinutes($stuckUnpaidMins))
            ->count();

        $items = array_values(array_filter([
            [
                'key' => 'unaccepted',
                'label' => 'Unaccepted orders (>'.$unacceptedThresholdMins.' min)',
                'count' => $unacceptedPlacedCount,
                'href' => '/food-delivery/admin/orders',
                'severity' => 'danger',
            ],
            [
                'key' => 'refunds',
                'label' => 'Pending refunds',
                'count' => $pendingRefunds,
                'href' => '/food-delivery/admin/refund-requests',
                'severity' => 'warning',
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
                'href' => '/food-delivery/admin/pending-stores',
                'severity' => 'info',
            ],
            [
                'key' => 'payouts',
                'label' => 'Pending payout batches',
                'count' => $pendingPayoutBatches,
                'href' => '/food-delivery/admin/payouts',
                'severity' => 'info',
            ],
            [
                'key' => 'unpaid',
                'label' => 'Stuck unpaid checkouts',
                'count' => $stuckUnpaidCount,
                'href' => '/food-delivery/admin/orders',
                'severity' => 'secondary',
            ],
        ], fn (array $row) => $row['count'] > 0));

        return [
            'open_orders_total' => array_sum(array_column($openOrdersByStatus, 'count')),
            'open_orders_by_status' => $openOrdersByStatus,
            'unaccepted_placed_count' => $unacceptedPlacedCount,
            'unaccepted_threshold_mins' => $unacceptedThresholdMins,
            'pending_refunds_count' => $pendingRefunds,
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
        $cancelled = $this->cancelledStatusValues();
        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];

        $todayOrders = $this->scopedOrders($filters)
            ->whereDate('food_orders.created_at', $today)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->count();
        $yesterdayOrders = $this->scopedOrders($filters)
            ->whereDate('food_orders.created_at', $yesterday)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->count();

        $todayGmv = (float) $this->scopedOrders($filters)
            ->whereDate('food_orders.created_at', $today)
            ->whereIn('food_orders.status', $completed)
            ->sum('food_orders.total_price');
        $yesterdayGmv = (float) $this->scopedOrders($filters)
            ->whereDate('food_orders.created_at', $yesterday)
            ->whereIn('food_orders.status', $completed)
            ->sum('food_orders.total_price');

        $completedToday = $this->scopedOrders($filters)
            ->whereDate('food_orders.created_at', $today)
            ->whereIn('food_orders.status', $completed)
            ->count();

        $periodStats = $this->periodRollup($filters, $period['from'], $period['to']);
        $priorStats = $this->periodRollup($filters, $period['prior_from'], $period['prior_to']);

        $approved = FoodStore::query()->where('approve', true)->count();
        $active = FoodStore::query()->where('approve', true)->where('active', true)->count();
        $openNow = FoodStore::query()->where('approve', true)->where('active', true)->where('is_open', true)->count();

        return [
            'today_orders' => $todayOrders,
            'today_orders_prior' => $yesterdayOrders,
            'today_gmv' => round($todayGmv, 2),
            'today_gmv_prior' => round($yesterdayGmv, 2),
            'completed_today' => $completedToday,
            'active_restaurants' => $active,
            'approved_restaurants' => $approved,
            'open_now_restaurants' => $openNow,
            'period_orders' => $periodStats['orders'],
            'period_orders_prior' => $priorStats['orders'],
            'period_gmv' => $periodStats['gmv'],
            'period_gmv_prior' => $priorStats['gmv'],
            'period_food_gmv' => $periodStats['food_gmv'],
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
     * @return array{orders: int, completed: int, cancelled: int, gmv: float, food_gmv: float, commission: float, aov: float, cancellation_rate: float, promo_discount: float}
     */
    private function periodRollup(array $filters, string $from, string $to): array
    {
        $cancelled = $this->cancelledStatusValues();
        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];

        $base = $this->scopedOrders($filters)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to);

        $orders = (clone $base)->count();
        $cancelledCount = (clone $base)->whereIn('food_orders.status', $cancelled)->count();
        $completedCount = (clone $base)->whereIn('food_orders.status', $completed)->count();
        $gmv = (float) (clone $base)->whereIn('food_orders.status', $completed)->sum('food_orders.total_price');
        $foodGmv = (float) (clone $base)->whereNotIn('food_orders.status', $cancelled)->sum('food_orders.store_price');
        $commission = (float) (clone $base)->whereIn('food_orders.status', $completed)->sum('food_orders.admin_commission_amount');
        $promo = (float) (clone $base)->whereIn('food_orders.status', $completed)->sum('food_orders.promo_discount_amount');
        $den = max($completedCount, 1);

        return [
            'orders' => $orders,
            'completed' => $completedCount,
            'cancelled' => $cancelledCount,
            'gmv' => round($gmv, 2),
            'food_gmv' => round($foodGmv, 2),
            'commission' => round($commission, 2),
            'aov' => round($gmv / $den, 2),
            'cancellation_rate' => $orders > 0 ? round(($cancelledCount / $orders) * 100, 1) : 0.0,
            'promo_discount' => round($promo, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{day: string, orders_count: int, gmv: float, food_gmv: float}>
     */
    private function dailyTrend(array $filters, string $from, string $to): array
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
            ->selectRaw(
                'SUM(CASE WHEN food_orders.status NOT IN ('.implode(',', array_fill(0, count($cancelled), '?')).') THEN food_orders.store_price ELSE 0 END) as food_gmv',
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
                'food_gmv' => round((float) ($row->food_gmv ?? 0), 2),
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
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->selectRaw('food_orders.status as status, COUNT(*) as aggregate')
            ->groupBy('food_orders.status')
            ->get();

        return $rows->map(function ($row) {
            $status = $row->status instanceof FoodOrderStatus
                ? $row->status
                : FoodOrderStatus::tryFrom((string) $row->status);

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
            ->orderByDesc('food_orders.created_at')
            ->limit($limit)
            ->get([
                'food_orders.id',
                'food_orders.order_no',
                'food_orders.food_store_id',
                'food_orders.user_id',
                'food_orders.status',
                'food_orders.total_price',
                'food_orders.created_at',
                'food_orders.payment_method',
            ])
            ->map(function (FoodOrder $order) {
                $status = $order->status instanceof FoodOrderStatus
                    ? $order->status
                    : FoodOrderStatus::tryFrom((string) $order->status);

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
        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];

        return $this->scopedOrders($filters)
            ->whereIn('food_orders.status', $completed)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->selectRaw("COALESCE(food_orders.payment_method, CONCAT('opt_', food_orders.payment_opt), 'unknown') as pay_key")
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
     * @return list<array{key: string, label: string, count: int, food_gmv: float}>
     */
    private function channelMix(array $filters, string $from, string $to): array
    {
        $cancelled = $this->cancelledStatusValues();

        return $this->scopedOrders($filters)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->selectRaw('food_orders.order_channel as channel')
            ->selectRaw('COUNT(*) as aggregate')
            ->selectRaw(
                'SUM(CASE WHEN food_orders.status NOT IN ('.implode(',', array_fill(0, count($cancelled), '?')).') THEN food_orders.store_price ELSE 0 END) as food_gmv',
                $cancelled
            )
            ->groupBy('food_orders.order_channel')
            ->get()
            ->map(function ($row) {
                $channel = $row->channel instanceof FoodOrderChannel
                    ? $row->channel->value
                    : (string) $row->channel;

                return [
                    'key' => $channel,
                    'label' => $channel === FoodOrderChannel::Pos->value ? 'POS' : 'Online',
                    'count' => (int) $row->aggregate,
                    'food_gmv' => round((float) $row->food_gmv, 2),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function topRestaurants(array $filters, string $from, string $to, int $limit): array
    {
        $cancelled = $this->cancelledStatusValues();
        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];

        return $this->scopedOrders($filters)
            ->join('food_stores', 'food_stores.id', '=', 'food_orders.food_store_id')
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->select('food_stores.id', 'food_stores.name', 'food_stores.rating')
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('SUM(CASE WHEN food_orders.status IN (?, ?) THEN 1 ELSE 0 END) as completed_count', $completed)
            ->selectRaw(
                'SUM(CASE WHEN food_orders.status NOT IN ('.implode(',', array_fill(0, count($cancelled), '?')).') THEN food_orders.store_price ELSE 0 END) as food_gmv',
                $cancelled
            )
            ->selectRaw(
                'SUM(CASE WHEN food_orders.status IN ('.implode(',', array_fill(0, count($cancelled), '?')).') THEN 1 ELSE 0 END) as cancelled_count',
                $cancelled
            )
            ->groupBy('food_stores.id', 'food_stores.name', 'food_stores.rating')
            ->orderByDesc('food_gmv')
            ->limit($limit)
            ->get()
            ->map(function ($row) {
                $orders = max((int) $row->orders_count, 1);

                return [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'orders_count' => (int) $row->orders_count,
                    'completed_count' => (int) $row->completed_count,
                    'food_gmv' => round((float) $row->food_gmv, 2),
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
    private function topItems(array $filters, string $from, string $to, int $limit): array
    {
        $cancelled = $this->cancelledStatusValues();

        $query = FoodOrderItem::query()
            ->select('food_menu_items.name')
            ->selectRaw('SUM(food_order_items.quantity) as total_qty')
            ->selectRaw('SUM(food_order_items.price) as total_revenue')
            ->join('food_orders', 'food_orders.id', '=', 'food_order_items.food_order_id')
            ->join('food_menu_items', 'food_menu_items.id', '=', 'food_order_items.food_menu_item_id')
            ->whereNotIn('food_orders.status', $cancelled)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to);

        $this->applyOrderFilters($query, $filters, 'food_orders');

        return $query
            ->groupBy('food_menu_items.id', 'food_menu_items.name')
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
     * @return list<array{hour: int, label: string, orders_count: int}>
     */
    private function peakHours(array $filters, string $from, string $to): array
    {
        $rows = $this->scopedOrders($filters)
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->selectRaw('HOUR(food_orders.created_at) as hour_num')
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
        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];

        return $this->scopedOrders($filters)
            ->join('food_stores', 'food_stores.id', '=', 'food_orders.food_store_id')
            ->leftJoin('zones', 'zones.id', '=', 'food_stores.zone_id')
            ->whereIn('food_orders.status', $completed)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->selectRaw('food_stores.zone_id as zone_id')
            ->selectRaw("COALESCE(zones.name, 'Unassigned') as zone_name")
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('SUM(food_orders.total_price) as gmv')
            ->groupBy('food_stores.zone_id', 'zones.name')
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
            ->where('food_orders.status', '!=', FoodOrderStatus::PendingPayment)
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->whereNotNull('food_orders.user_id')
            ->distinct()
            ->pluck('food_orders.user_id');

        if ($periodUsers->isEmpty()) {
            return ['new' => 0, 'returning' => 0];
        }

        $firstOrders = FoodOrder::query()
            ->selectRaw('user_id, MIN(created_at) as first_at')
            ->whereIn('user_id', $periodUsers)
            ->where('status', '!=', FoodOrderStatus::PendingPayment)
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
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function driverScorecard(array $filters, string $from, string $to, int $limit): array
    {
        if (! \Schema::hasTable('requests')) {
            return [];
        }

        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];

        $query = $this->scopedOrders($filters)
            ->join('requests', 'requests.id', '=', 'food_orders.request_id')
            ->leftJoin('drivers', 'drivers.id', '=', 'requests.driver_id')
            ->leftJoin('users', 'users.id', '=', 'drivers.user_id')
            ->whereIn('food_orders.status', $completed)
            ->whereNotNull('requests.driver_id')
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to)
            ->selectRaw('requests.driver_id as driver_id')
            ->selectRaw("COALESCE(NULLIF(drivers.name, ''), users.name, CONCAT('Driver #', requests.driver_id)) as driver_name")
            ->selectRaw('COUNT(*) as deliveries')
            ->selectRaw('SUM(food_orders.total_price) as gmv')
            ->selectRaw('SUM(COALESCE(food_orders.delivery_fee_driver_amount, 0)) as driver_fee')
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
        if (! \Schema::hasTable('food_order_cancellations')) {
            return [];
        }

        $query = FoodOrderCancellation::query()
            ->from('food_order_cancellations')
            ->join('food_orders', 'food_orders.id', '=', 'food_order_cancellations.food_order_id')
            ->leftJoin('food_cancellation_reasons', 'food_cancellation_reasons.id', '=', 'food_order_cancellations.reason_id')
            ->whereDate('food_orders.created_at', '>=', $from)
            ->whereDate('food_orders.created_at', '<=', $to);

        $this->applyOrderFilters($query, $filters, 'food_orders');

        return $query
            ->selectRaw("COALESCE(food_cancellation_reasons.analytics_tag, food_order_cancellations.reason_code, food_order_cancellations.cancelled_by, 'unknown') as tag")
            ->selectRaw("COALESCE(food_cancellation_reasons.label, food_order_cancellations.reason_text, food_order_cancellations.reason_code, 'Other') as label")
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
     * @param  array<string, mixed>  $filters
     * @return list<array{code: string, uses: int, discount_total: float}>
     */
    private function promoEffectiveness(array $filters, string $from, string $to, int $limit): array
    {
        $query = FoodPromoCodeUsage::query()
            ->join('food_promo_codes', 'food_promo_codes.id', '=', 'food_promo_code_usages.promo_code_id')
            ->leftJoin('food_orders', 'food_orders.id', '=', 'food_promo_code_usages.food_order_id')
            ->whereDate('food_promo_code_usages.created_at', '>=', $from)
            ->whereDate('food_promo_code_usages.created_at', '<=', $to);

        if (! empty($filters['store_id'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('food_promo_codes.store_id', (int) $filters['store_id'])
                    ->orWhere('food_orders.food_store_id', (int) $filters['store_id']);
            });
        }

        return $query
            ->selectRaw('food_promo_codes.code as code')
            ->selectRaw('COUNT(*) as uses')
            ->selectRaw('SUM(food_promo_code_usages.discount_applied) as discount_total')
            ->groupBy('food_promo_codes.id', 'food_promo_codes.code')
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
     * @return array{stores: list<array{id: int, name: string}>, zones: list<array{id: int, name: string}>}
     */
    private function filterOptions(): array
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

    private function paymentLabel(string $key): string
    {
        return match (strtolower($key)) {
            'cash', 'opt_1' => 'Cash',
            'card', 'opt_2' => 'Card',
            'upi', 'wallet', 'opt_3' => 'UPI / Wallet',
            default => ucfirst(str_replace(['opt_', '_'], ['', ' '], $key)),
        };
    }
}
