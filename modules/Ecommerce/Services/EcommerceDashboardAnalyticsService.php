<?php

namespace Modules\Ecommerce\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Models\EcommerceStore;

/**
 * @group Ecommerce-Service-DashboardAnalytics
 *
 * The marketplace dashboard: a period with its previous period for comparison, what needs a person, the live funnel,
 * trends, who sells what, where and when, customers, cash held by drivers, returns and cancellations, and how fast
 * orders move. Same shape of answers as the Food and Grocery dashboards, built from seller shares (a seller share is
 * the unit that is confirmed, delivered, returned and paid out).
 *
 * Money follows the reports: GMV is the value of shares that were not rejected, cancelled, expired or unpaid;
 * commission and delivery times are counted on delivered shares. Everything is read-only.
 */
class EcommerceDashboardAnalyticsService
{
    private const DEAD = [Status::SellerRejected->value, Status::Cancelled->value, Status::Expired->value, Status::PendingPayment->value];

    private const OPEN = [Status::Placed->value, Status::SellerConfirmed->value, Status::Packed->value, Status::AwaitingCourier->value, Status::CourierAssigned->value, Status::OutForDelivery->value];

    private const TROUBLE = [Status::CourierUnavailable->value, Status::DeliveryFailed->value, Status::ReturningToSeller->value];

    /** Rows read into PHP for time-of-day and delivery-speed figures (a sample window, newest first). */
    private const SAMPLE = 20000;

    public function __construct(private readonly EcommerceCatalogStatsService $catalog, private readonly EcommerceHealthService $health)
    {
    }

    /**
     * @param  array{preset?: string|null, date_from?: string|null, date_to?: string|null, seller_id?: int|string|null, zone_id?: string|null, payment_method?: string|null}  $input
     * @return array<string, mixed>
     */
    public function build(array $input = []): array
    {
        $period = $this->period($input);
        $filters = [
            'preset' => $period['preset'], 'date_from' => $period['from'], 'date_to' => $period['to'],
            'seller_id' => ! empty($input['seller_id']) ? (int) $input['seller_id'] : null,
            'zone_id' => ! empty($input['zone_id']) ? (string) $input['zone_id'] : null,
            'payment_method' => in_array($input['payment_method'] ?? null, EcommerceReportService::PAYMENTS, true) ? $input['payment_method'] : null,
        ];

        $attention = $this->attention();

        return [
            'filters' => $filters,
            'period' => $period,
            'attention' => $attention,
            'kpis' => $this->kpis($filters, $period),
            'trends' => ['daily' => $this->daily($filters, $period['from'], $period['to'])],
            'status_breakdown' => $this->statusMix($filters, $period['from'], $period['to']),
            'open_orders_by_status' => $attention['open_orders_by_status'],
            'recent_orders' => $this->recent($filters, 12),
            'payment_mix' => $this->paymentMix($filters, $period['from'], $period['to']),
            'top_sellers' => $this->topSellers($filters, $period['from'], $period['to'], 8),
            'top_products' => $this->topProducts($filters, $period['from'], $period['to'], 8),
            'peak_hours' => $this->peakHours($filters, $period['from'], $period['to']),
            'zones' => $this->zones($filters, $period['from'], $period['to'], 8),
            'customers' => $this->customers($filters, $period['from'], $period['to']),
            'cod' => $this->cod(),
            'drivers' => $this->drivers($filters, $period['from'], $period['to'], 8),
            'cancel_reasons' => $this->cancelReasons($filters, $period['from'], $period['to']),
            'return_reasons' => $this->returnReasons($filters, $period['from'], $period['to']),
            'sla' => $this->sla($filters, $period['from'], $period['to']),
            'counts' => $this->catalog->marketplace(),
            'top_categories' => $this->catalog->topCategories(),
            'lifetime_delivered' => (int) DB::table('ecommerce_sub_orders')->where('status', Status::Delivered->value)->count(),
            'filter_options' => ['sellers' => EcommerceStore::query()->orderBy('name')->get(['id', 'name']), 'zones' => $this->zoneOptions()],
            // The hourly health check's findings (shown as a banner) and the original headline numbers.
            'health' => $this->health->last(),
            'operations' => $this->operations(),
        ];
    }

    // ------------------------------------------------------------------ period

    /** @return array{preset: string, from: string, to: string, prior_from: string, prior_to: string, label: string} */
    private function period(array $input): array
    {
        $preset = in_array($input['preset'] ?? null, EcommerceReportService::PRESETS, true) ? $input['preset'] : '7d';
        $today = CarbonImmutable::today();

        if ($preset === 'custom' && ! empty($input['date_from']) && ! empty($input['date_to'])) {
            $from = CarbonImmutable::parse($input['date_from'])->startOfDay();
            $to = CarbonImmutable::parse($input['date_to'])->startOfDay();
            if ($from->greaterThan($to)) {
                [$from, $to] = [$to, $from];
            }
            if ($from->diffInDays($to) > 365) {
                $from = $to->subDays(365);
            }
            $days = $from->diffInDays($to) + 1;

            return $this->range('custom', $from, $to, $to->isSameDay($from) ? $from->toDateString() : $from->toDateString().' → '.$to->toDateString(), $days);
        }

        return match ($preset) {
            'today' => $this->range('today', $today, $today, 'Today', 1),
            '30d' => $this->range('30d', $today->subDays(29), $today, 'Last 30 days', 30),
            'mtd' => $this->mtd($today),
            default => $this->range('7d', $today->subDays(6), $today, 'Last 7 days', 7),
        };
    }

    private function range(string $preset, CarbonImmutable $from, CarbonImmutable $to, string $label, int $days): array
    {
        return ['preset' => $preset, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'prior_from' => $from->subDays($days)->toDateString(), 'prior_to' => $from->subDay()->toDateString(), 'label' => $label];
    }

    private function mtd(CarbonImmutable $today): array
    {
        $from = $today->startOfMonth();
        $days = $from->diffInDays($today) + 1;

        return $this->range('mtd', $from, $today, 'Month to date', $days);
    }

    // ------------------------------------------------------------------ shared query

    /** Shares placed on or between two dates, never the unpaid ones, narrowed by the dashboard filters. */
    private function shares(array $filters, string $from, string $to, bool $withStore = false)
    {
        $q = DB::table('ecommerce_sub_orders as s')->join('ecommerce_orders as o', 'o.id', '=', 's.ecommerce_order_id')
            ->whereDate('s.created_at', '>=', $from)->whereDate('s.created_at', '<=', $to)->where('s.status', '!=', Status::PendingPayment->value);
        if ($filters['seller_id']) {
            $q->where('s.ecommerce_store_id', $filters['seller_id']);
        }
        if ($filters['payment_method']) {
            $q->where('o.payment_method', $filters['payment_method']);
        }
        if ($withStore || $filters['zone_id']) {
            $q->join('ecommerce_stores as st', 'st.id', '=', 's.ecommerce_store_id');
        }
        if ($filters['zone_id']) {
            $q->where('st.zone_id', $filters['zone_id']);
        }

        return $q;
    }

    private function dead(): string
    {
        return "'".implode("','", self::DEAD)."'";
    }

    // ------------------------------------------------------------------ what needs a person

    /** @return array<string, mixed> */
    private function attention(): array
    {
        $confirmWindow = (int) (get_settings('ecommerce_seller_confirm_hours') ?: 12);
        $count = fn (string $table, callable $where) => (int) $where(DB::table($table))->count();

        $open = DB::table('ecommerce_sub_orders')->whereIn('status', self::OPEN)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $byStatus = [];
        foreach (self::OPEN as $status) {
            $byStatus[] = ['status' => $status, 'label' => ucfirst(str_replace('_', ' ', $status)), 'count' => (int) ($open[$status] ?? 0)];
        }

        $late = $count('ecommerce_sub_orders', fn ($q) => $q->where('status', Status::Placed->value)->whereNotNull('seller_confirm_by')->where('seller_confirm_by', '<', now()));
        $trouble = $count('ecommerce_sub_orders', fn ($q) => $q->whereIn('status', self::TROUBLE));
        $returns = $count('ecommerce_return_requests', fn ($q) => $q->where(fn ($w) => $w->where('status', 'disputed')->orWhere(fn ($x) => $x->where('status', 'approved')->whereNotNull('pickup_unavailable_at'))));
        $refunds = $count('ecommerce_refund_requests', fn ($q) => $q->where('status', 'requested'));
        $payouts = $count('ecommerce_seller_payouts', fn ($q) => $q->where('status', 'pending'));
        $owners = $count('ecommerce_store_owners', fn ($q) => $q->where('approve', false)->where('status', '!=', 'suspended'));
        $stores = $count('ecommerce_stores', fn ($q) => $q->where('approve', false)->where('status', '!=', 'suspended'));
        $reviews = Schema::hasTable('ecommerce_reviews') ? $count('ecommerce_reviews', fn ($q) => $q->where('status', 'flagged')) : 0;

        $items = array_values(array_filter([
            ['key' => 'late_confirm', 'label' => 'Orders past the seller\'s confirm time', 'count' => $late, 'severity' => 'danger', 'href' => '/ecommerce/admin/orders'],
            ['key' => 'delivery_trouble', 'label' => 'Orders with delivery trouble', 'count' => $trouble, 'severity' => 'danger', 'href' => '/ecommerce/admin/orders'],
            ['key' => 'returns', 'label' => 'Returns needing a decision', 'count' => $returns, 'severity' => 'warning', 'href' => '/ecommerce/admin/returns'],
            ['key' => 'refunds', 'label' => 'Card refunds to pay', 'count' => $refunds, 'severity' => 'warning', 'href' => '/ecommerce/admin/refund-requests'],
            ['key' => 'payouts', 'label' => 'Seller payouts to pay', 'count' => $payouts, 'severity' => 'info', 'href' => '/ecommerce/admin/payouts'],
            ['key' => 'owners', 'label' => 'Sellers awaiting approval', 'count' => $owners, 'severity' => 'info', 'href' => '/ecommerce/admin/pending-store-owners'],
            ['key' => 'stores', 'label' => 'Branches awaiting approval', 'count' => $stores, 'severity' => 'info', 'href' => '/ecommerce/admin/pending-stores'],
            ['key' => 'reviews', 'label' => 'Reviews flagged for moderation', 'count' => $reviews, 'severity' => 'info', 'href' => '/ecommerce/admin/reviews'],
        ], fn ($i) => $i['count'] > 0));

        return [
            'open_orders_total' => (int) $open->sum(),
            'open_orders_by_status' => $byStatus,
            'late_confirm_count' => $late,
            'confirm_window_hours' => $confirmWindow,
            'delivery_trouble_count' => $trouble,
            'returns_needing_attention' => $returns,
            'refund_requests_pending' => $refunds,
            'pending_payout_batches' => $payouts,
            'pending_owner_approvals' => $owners,
            'pending_store_approvals' => $stores,
            'pending_payout_amount' => round((float) DB::table('ecommerce_seller_payouts')->where('status', 'pending')->sum('amount'), 2),
            'items' => $items,
        ];
    }

    /** What needs a person today, unfiltered (the numbers the dashboard has always shown). @return array<string, int|float> */
    private function operations(): array
    {
        $count = fn (string $table, callable $where) => (int) $where(DB::table($table))->count();

        return [
            'orders_today' => $count('ecommerce_sub_orders', fn ($q) => $q->whereDate('created_at', today())),
            'gmv_today' => round((float) DB::table('ecommerce_sub_orders')->whereDate('created_at', today())->whereNotIn('status', ['seller_rejected', 'cancelled', 'expired'])->sum('total'), 2),
            'shares_needing_attention' => $count('ecommerce_sub_orders', fn ($q) => $q->whereIn('status', self::TROUBLE)),
            'returns_needing_attention' => $count('ecommerce_return_requests', fn ($q) => $q->where(fn ($w) => $w->where('status', 'disputed')->orWhere(fn ($x) => $x->where('status', 'approved')->whereNotNull('pickup_unavailable_at')))),
            'refund_requests_pending' => $count('ecommerce_refund_requests', fn ($q) => $q->where('status', 'requested')),
            'payouts_waiting' => $count('ecommerce_seller_payouts', fn ($q) => $q->where('status', 'pending')),
        ];
    }

    // ------------------------------------------------------------------ headline numbers

    /** @return array<string, mixed> */
    private function kpis(array $filters, array $period): array
    {
        $dead = $this->dead();
        $roll = fn (string $from, string $to) => $this->shares($filters, $from, $to)->selectRaw("COUNT(*) as orders,
                SUM(CASE WHEN s.status NOT IN ($dead) THEN s.total ELSE 0 END) as gmv,
                SUM(CASE WHEN s.status NOT IN ($dead) THEN 1 ELSE 0 END) as live,
                SUM(CASE WHEN s.status IN ('seller_rejected','cancelled','expired') THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN s.status = 'delivered' THEN s.commission_amount ELSE 0 END) as commission")->first();

        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $now = $roll($period['from'], $period['to']);
        $prior = $roll($period['prior_from'], $period['prior_to']);
        $t = $roll($today, $today);
        $y = $roll($yesterday, $yesterday);

        $rate = fn ($r) => (int) ($r->orders ?? 0) > 0 ? round(((int) $r->failed / (int) $r->orders) * 100, 1) : 0.0;
        $stores = EcommerceStore::query();

        return [
            'today_orders' => (int) ($t->orders ?? 0), 'today_orders_prior' => (int) ($y->orders ?? 0),
            'today_gmv' => $this->m($t->gmv ?? 0), 'today_gmv_prior' => $this->m($y->gmv ?? 0),
            'period_orders' => (int) ($now->orders ?? 0), 'period_orders_prior' => (int) ($prior->orders ?? 0),
            'period_gmv' => $this->m($now->gmv ?? 0), 'period_gmv_prior' => $this->m($prior->gmv ?? 0),
            'period_commission' => $this->m($now->commission ?? 0),
            'aov' => (int) ($now->live ?? 0) > 0 ? round((float) $now->gmv / (int) $now->live, 2) : 0.0,
            'cancellation_rate' => $rate($now), 'cancellation_rate_prior' => $rate($prior),
            'active_sellers' => (clone $stores)->where('approve', true)->where('active', true)->count(),
            'open_now_sellers' => (clone $stores)->where('approve', true)->where('active', true)->where('is_open', true)->count(),
            'approved_sellers' => (clone $stores)->where('approve', true)->count(),
        ];
    }

    /** @return list<array{day: string, orders_count: int, gmv: float}> */
    private function daily(array $filters, string $from, string $to): array
    {
        $dead = $this->dead();
        $rows = $this->shares($filters, $from, $to)->selectRaw("DATE(s.created_at) as day, COUNT(*) as orders_count, SUM(CASE WHEN s.status NOT IN ($dead) THEN s.total ELSE 0 END) as gmv")
            ->groupBy(DB::raw('DATE(s.created_at)'))->orderBy('day')->get()->keyBy('day');

        $out = [];
        for ($d = CarbonImmutable::parse($from); $d->lessThanOrEqualTo(CarbonImmutable::parse($to)); $d = $d->addDay()) {
            $r = $rows[$d->toDateString()] ?? null;
            $out[] = ['day' => $d->toDateString(), 'orders_count' => (int) ($r->orders_count ?? 0), 'gmv' => $this->m($r->gmv ?? 0)];
        }

        return $out;
    }

    /** @return list<array{status: string, label: string, count: int}> */
    private function statusMix(array $filters, string $from, string $to): array
    {
        return $this->shares($filters, $from, $to)->selectRaw('s.status as status, COUNT(*) as n')->groupBy('s.status')->orderByDesc('n')->get()
            ->map(fn ($r) => ['status' => $r->status, 'label' => ucfirst(str_replace('_', ' ', $r->status)), 'count' => (int) $r->n])->all();
    }

    /** @return list<array<string, mixed>> */
    private function recent(array $filters, int $limit): array
    {
        return $this->shares($filters, '2000-01-01', now()->toDateString(), true)
            ->select('s.id', 's.sub_order_no', 'o.order_no', 'st.name as seller', 'o.contact_name', 's.status', 's.total', 's.created_at')
            ->orderByDesc('s.id')->limit($limit)->get()->map(fn ($r) => [
                'id' => (int) $r->id, 'order_no' => $r->sub_order_no, 'parent_order_no' => $r->order_no, 'store_name' => $r->seller, 'customer_name' => $r->contact_name,
                'status' => $r->status, 'status_label' => ucfirst(str_replace('_', ' ', $r->status)), 'total_price' => $this->m($r->total), 'created_at' => (string) $r->created_at,
            ])->all();
    }

    /** @return list<array{key: string, label: string, count: int, gmv: float}> */
    private function paymentMix(array $filters, string $from, string $to): array
    {
        $labels = ['cod' => 'Cash on delivery', 'wallet' => 'Wallet', 'online' => 'Online payment'];
        $dead = $this->dead();

        return $this->shares($filters, $from, $to)->whereNotIn('s.status', self::DEAD)->selectRaw('o.payment_method as method, COUNT(*) as n, SUM(s.total) as gmv')->groupBy('o.payment_method')->orderByDesc('n')->get()
            ->map(fn ($r) => ['key' => (string) $r->method, 'label' => $labels[$r->method] ?? (string) $r->method, 'count' => (int) $r->n, 'gmv' => $this->m($r->gmv)])->all();
    }

    // ------------------------------------------------------------------ who sells what, where, when

    /** @return list<array<string, mixed>> */
    private function topSellers(array $filters, string $from, string $to, int $limit): array
    {
        $dead = $this->dead();

        return $this->shares($filters, $from, $to, true)->selectRaw("st.id as id, st.name as name, st.rating as rating, COUNT(*) as orders_count,
                SUM(CASE WHEN s.status NOT IN ($dead) THEN s.total ELSE 0 END) as gmv,
                SUM(CASE WHEN s.status IN ('seller_rejected','cancelled','expired') THEN 1 ELSE 0 END) as failed")
            ->groupBy('st.id', 'st.name', 'st.rating')->orderByDesc('gmv')->limit($limit)->get()->map(fn ($r) => [
                'id' => (int) $r->id, 'name' => $r->name, 'orders_count' => (int) $r->orders_count, 'gmv' => $this->m($r->gmv),
                'cancel_rate' => (int) $r->orders_count > 0 ? round(((int) $r->failed / (int) $r->orders_count) * 100, 1) : 0.0, 'rating' => $r->rating !== null ? round((float) $r->rating, 1) : null,
            ])->all();
    }

    /** @return list<array{name: string, quantity: int, revenue: float}> */
    private function topProducts(array $filters, string $from, string $to, int $limit): array
    {
        return $this->shares($filters, $from, $to)->join('ecommerce_sub_order_items as i', 'i.ecommerce_sub_order_id', '=', 's.id')->whereNotIn('s.status', self::DEAD)
            ->selectRaw('i.product_name as name, SUM(i.quantity) as quantity, SUM(i.line_total) as revenue')->groupBy('i.product_name')->orderByDesc('revenue')->limit($limit)->get()
            ->map(fn ($r) => ['name' => $r->name, 'quantity' => (int) $r->quantity, 'revenue' => $this->m($r->revenue)])->all();
    }

    /** @return list<array{hour: int, label: string, orders_count: int}> 24 buckets, bucketed in PHP so it works on any database */
    private function peakHours(array $filters, string $from, string $to): array
    {
        $buckets = array_fill(0, 24, 0);
        foreach ($this->shares($filters, $from, $to)->orderByDesc('s.id')->limit(self::SAMPLE)->pluck('s.created_at') as $at) {
            $buckets[(int) CarbonImmutable::parse($at)->format('G')]++;
        }

        return array_map(fn ($h) => ['hour' => $h, 'label' => sprintf('%02d:00', $h), 'orders_count' => $buckets[$h]], array_keys($buckets));
    }

    /** @return list<array{name: string, orders_count: int, gmv: float}> */
    private function zones(array $filters, string $from, string $to, int $limit): array
    {
        $q = $this->shares($filters + [], $from, $to, true);

        return $q->leftJoin('zones as z', 'z.id', '=', 'st.zone_id')->whereNotIn('s.status', self::DEAD)
            ->selectRaw("COALESCE(z.name, 'No zone') as name, COUNT(*) as orders_count, SUM(s.total) as gmv")->groupBy(DB::raw("COALESCE(z.name, 'No zone')"))->orderByDesc('gmv')->limit($limit)->get()
            ->map(fn ($r) => ['name' => $r->name, 'orders_count' => (int) $r->orders_count, 'gmv' => $this->m($r->gmv)])->all();
    }

    /** @return list<array{id: string, name: string}> */
    private function zoneOptions(): array
    {
        return Schema::hasTable('zones') ? DB::table('zones')->orderBy('name')->get(['id', 'name'])->map(fn ($z) => ['id' => (string) $z->id, 'name' => (string) $z->name])->all() : [];
    }

    /** @return array{new: int, returning: int} customers who ordered in the period, by whether the period holds their first marketplace order */
    private function customers(array $filters, string $from, string $to): array
    {
        $ids = $this->shares($filters, $from, $to)->distinct()->pluck('o.user_id');
        if ($ids->isEmpty()) {
            return ['new' => 0, 'returning' => 0];
        }
        $first = DB::table('ecommerce_orders')->whereIn('user_id', $ids)->selectRaw('user_id, MIN(DATE(created_at)) as first_day')->groupBy('user_id')->pluck('first_day', 'user_id');
        $new = $ids->filter(fn ($id) => isset($first[$id]) && $first[$id] >= $from)->count();

        return ['new' => $new, 'returning' => $ids->count() - $new];
    }

    // ------------------------------------------------------------------ cash, drivers

    /** The driver cash ledger is shared by every module, so one driver has one amount owed. @return array<string, mixed> */
    private function cod(): array
    {
        $symbol = get_settings('currency_symbol') ?: '₹';
        if (! Schema::hasTable('driver_cod_balances')) {
            return ['total_pending' => 0, 'total_remitted' => 0, 'drivers_with_outstanding' => 0, 'overdue_drivers' => 0, 'pending_settlement_requests' => 0, 'blocked_drivers' => 0, 'currency_symbol' => $symbol, 'available' => false];
        }
        $limit = (float) (get_settings('food_cod_outstanding_limit') ?: 0);
        $balances = DB::table('driver_cod_balances');

        return [
            'available' => true,
            'total_pending' => $this->m((clone $balances)->sum('outstanding_amount')),
            'total_remitted' => $this->m((clone $balances)->sum('lifetime_remitted')),
            'drivers_with_outstanding' => (clone $balances)->where('outstanding_amount', '>', 0)->count(),
            'overdue_drivers' => (clone $balances)->where('outstanding_amount', '>', 0)->when($limit > 0, fn ($q) => $q->where('outstanding_amount', '>=', $limit * 0.5))
                ->where(fn ($q) => $q->whereNull('last_settlement_at')->orWhere('last_settlement_at', '<', now()->subDays(7)))->count(),
            'pending_settlement_requests' => Schema::hasTable('driver_settlements') ? DB::table('driver_settlements')->where('status', 'pending')->count() : 0,
            'blocked_drivers' => (clone $balances)->whereNotNull('cod_blocked_at')->count(),
            'currency_symbol' => $symbol,
        ];
    }

    /** @return list<array{driver_id: int, name: string, deliveries: int, gmv: float}> */
    private function drivers(array $filters, string $from, string $to, int $limit): array
    {
        if (! Schema::hasTable('courier_orders') || ! Schema::hasTable('drivers')) {
            return [];
        }

        return $this->shares($filters, $from, $to)->join('courier_orders as c', 'c.id', '=', 's.courier_order_id')->join('drivers as d', 'd.id', '=', 'c.claimed_by_driver_id')
            ->where('s.status', Status::Delivered->value)
            ->selectRaw('d.id as driver_id, d.name as name, COUNT(*) as deliveries, SUM(s.total) as gmv')->groupBy('d.id', 'd.name')->orderByDesc('deliveries')->limit($limit)->get()
            ->map(fn ($r) => ['driver_id' => (int) $r->driver_id, 'name' => $r->name ?: 'Driver #'.$r->driver_id, 'deliveries' => (int) $r->deliveries, 'gmv' => $this->m($r->gmv)])->all();
    }

    // ------------------------------------------------------------------ why things go wrong

    /** @return list<array{label: string, tag: string, count: int}> */
    private function cancelReasons(array $filters, string $from, string $to): array
    {
        return $this->shares($filters, $from, $to)->whereIn('s.status', [Status::Cancelled->value, Status::SellerRejected->value, Status::Expired->value])
            ->selectRaw("COALESCE(NULLIF(s.cancel_reason, ''), 'No reason given') as reason, COALESCE(s.cancelled_by, 'system') as who, COUNT(*) as n")
            ->groupBy(DB::raw("COALESCE(NULLIF(s.cancel_reason, ''), 'No reason given')"), DB::raw("COALESCE(s.cancelled_by, 'system')"))->orderByDesc('n')->limit(10)->get()
            ->map(fn ($r) => ['label' => (string) $r->reason, 'tag' => (string) $r->who, 'count' => (int) $r->n])->all();
    }

    /** @return list<array{reason: string, fault: string, count: int}> */
    private function returnReasons(array $filters, string $from, string $to): array
    {
        return $this->shares($filters, $from, $to)->join('ecommerce_return_requests as r', 'r.ecommerce_sub_order_id', '=', 's.id')
            ->selectRaw('r.reason_code as reason, r.fault as fault, COUNT(*) as n')->groupBy('r.reason_code', 'r.fault')->orderByDesc('n')->limit(10)->get()
            ->map(fn ($r) => ['reason' => str_replace('_', ' ', (string) $r->reason), 'fault' => (string) $r->fault, 'count' => (int) $r->n])->all();
    }

    // ------------------------------------------------------------------ speed

    /**
     * How long things take on delivered shares of the period, in minutes: the seller to confirm, to pack, the courier to
     * deliver, and the whole trip from the order to the door. Averages and the slowest tenth (p90).
     *
     * @return array<string, mixed>
     */
    private function sla(array $filters, string $from, string $to): array
    {
        $rows = $this->shares($filters, $from, $to)->where('s.status', Status::Delivered->value)->whereNotNull('s.delivered_at')
            ->orderByDesc('s.id')->limit(self::SAMPLE)->get(['s.created_at', 's.confirmed_at', 's.packed_at', 's.delivered_at']);
        if ($rows->isEmpty()) {
            return ['available' => false, 'delivered' => 0, 'message' => 'No delivered orders in this period yet.', 'steps' => []];
        }

        $minutes = fn ($a, $b) => ($a && $b) ? max(0, CarbonImmutable::parse($a)->diffInMinutes(CarbonImmutable::parse($b))) : null;
        $step = function (string $label, callable $pick) use ($rows) {
            $v = $rows->map($pick)->filter(fn ($m) => $m !== null)->sort()->values();
            if ($v->isEmpty()) {
                return ['label' => $label, 'avg_mins' => null, 'p90_mins' => null, 'samples' => 0];
            }

            return ['label' => $label, 'avg_mins' => round($v->avg(), 1), 'p90_mins' => (int) $v[(int) floor(($v->count() - 1) * 0.9)], 'samples' => $v->count()];
        };

        return [
            'available' => true,
            'delivered' => $rows->count(),
            'steps' => [
                $step('Order → seller confirmed', fn ($r) => $minutes($r->created_at, $r->confirmed_at)),
                $step('Confirmed → packed', fn ($r) => $minutes($r->confirmed_at, $r->packed_at)),
                $step('Packed → delivered (courier)', fn ($r) => $minutes($r->packed_at, $r->delivered_at)),
                $step('Order → delivered (whole trip)', fn ($r) => $minutes($r->created_at, $r->delivered_at)),
            ],
        ];
    }

    private function m(mixed $v): float
    {
        return round((float) $v, 2);
    }
}
