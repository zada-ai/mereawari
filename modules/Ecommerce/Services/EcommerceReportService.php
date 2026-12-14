<?php

namespace Modules\Ecommerce\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Models\EcommerceSellerLedgerEntry;
use Modules\Ecommerce\Models\EcommerceSellerPayout;

/**
 * @group Ecommerce-Service-Report
 *
 * Read-only marketplace reports for a date range (by the day an order was placed). Money columns come from the same
 * columns the payouts use, so a seller's report line, the ledger and a payout batch tie to one another:
 *   gmv        = totals of shares that were not rejected, cancelled or expired (what customers committed to)
 *   delivered  = shares delivered; commission is counted on those only
 *   refunded   = everything given back to customers on the shares in the range (failed deliveries, returns, cancels)
 * Each report returns [columns, rows] so the same data feeds the page and the CSV.
 */
class EcommerceReportService
{
    public const REPORTS = ['sales', 'orders', 'finance', 'refunds', 'sellers', 'categories', 'payouts'];

    public const PRESETS = ['today', '7d', '30d', 'mtd', 'custom'];

    public const PAYMENTS = ['cod', 'wallet', 'online'];

    /** Most rows the on-screen order report returns; exports return up to {@see EXPORT_LIMIT}. */
    public const PREVIEW_LIMIT = 500;

    public const EXPORT_LIMIT = 20000;

    private const DEAD = [Status::SellerRejected->value, Status::Cancelled->value, Status::Expired->value, Status::PendingPayment->value];

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} inclusive day range, at most one year */
    public function range(?string $from, ?string $to): array
    {
        $end = $to ? CarbonImmutable::parse($to)->endOfDay() : CarbonImmutable::now()->endOfDay();
        $start = $from ? CarbonImmutable::parse($from)->startOfDay() : $end->subDays(29)->startOfDay();
        if ($start->greaterThan($end)) {
            [$start, $end] = [$end->startOfDay(), $start->endOfDay()];
        }
        if ($start->startOfDay()->diffInDays($end->startOfDay()) > 365) {
            $start = $end->subDays(365)->startOfDay();   // a year of days, today included
        }

        return [$start, $end];
    }

    /**
     * The date range for a quick choice (today, last 7 days, last 30 days, month to date) or the custom from / to.
     *
     * @return array{0: ?string, 1: ?string} from and to as dates; null, null means "the default range"
     */
    public function resolvePreset(?string $preset, ?string $from, ?string $to): array
    {
        $today = CarbonImmutable::now();

        return match ($preset) {
            'today' => [$today->toDateString(), $today->toDateString()],
            '7d' => [$today->subDays(6)->toDateString(), $today->toDateString()],
            '30d' => [$today->subDays(29)->toDateString(), $today->toDateString()],
            'mtd' => [$today->startOfMonth()->toDateString(), $today->toDateString()],
            default => [$from, $to],
        };
    }

    /**
     * @param  array{seller_id?: int|string|null, status?: string|null, payment?: string|null}  $filters  narrow the order, finance, refund and sales reports
     * @return array{columns: array<int, array{key: string, label: string}>, rows: array<int, array<string, mixed>>, totals: array<string, mixed>}
     */
    public function build(string $report, ?string $from, ?string $to, array $filters = [], int $limit = self::PREVIEW_LIMIT): array
    {
        [$start, $end] = $this->range($from, $to);

        return match ($report) {
            'orders' => $this->orders($start, $end, $filters, $limit),
            'finance' => $this->finance($start, $end, $filters),
            'refunds' => $this->refunds($start, $end, $filters),
            'sales' => $this->sales($start, $end),
            'sellers' => $this->sellers($start, $end),
            'categories' => $this->categories($start, $end),
            'payouts' => $this->payouts($start, $end),
            default => throw new \InvalidArgumentException('Unknown report.'),
        };
    }


    /** Shares placed in the range (never the unpaid ones), narrowed by the optional seller / status / payment filters. */
    private function shares(CarbonImmutable $start, CarbonImmutable $end, array $filters)
    {
        $q = DB::table('ecommerce_sub_orders as s')->join('ecommerce_orders as o', 'o.id', '=', 's.ecommerce_order_id')
            ->whereBetween('s.created_at', [$start, $end])->where('s.status', '!=', Status::PendingPayment->value);
        if (! empty($filters['seller_id'])) {
            $q->where('s.ecommerce_store_id', (int) $filters['seller_id']);
        }
        if (! empty($filters['status']) && in_array($filters['status'], array_map(fn ($c) => $c->value, Status::cases()), true)) {
            $q->where('s.status', $filters['status']);
        }
        if (! empty($filters['payment']) && in_array($filters['payment'], self::PAYMENTS, true)) {
            $q->where('o.payment_method', $filters['payment']);
        }

        return $q;
    }

    /** One line per seller share: who bought what from whom, what it cost, what the platform and the seller get. */
    private function orders(CarbonImmutable $start, CarbonImmutable $end, array $filters, int $limit): array
    {
        $rows = $this->shares($start, $end, $filters)->join('ecommerce_stores as st', 'st.id', '=', 's.ecommerce_store_id')
            ->select('s.sub_order_no', 'o.order_no', 's.created_at', 'o.contact_name', 'st.name as seller', 's.status', 'o.payment_method', 's.items_total', 's.shipping_fee', 's.handling_fee', 's.platform_fee', 's.discount_total', 's.tax_total', 's.total', 's.commission_amount', 's.seller_net', 's.refunded_amount')
            ->orderBy('s.created_at')->orderBy('s.id')->limit(max(1, min($limit, self::EXPORT_LIMIT)))->get();

        $data = $rows->map(fn ($r) => [
            'order_no' => $r->order_no, 'share_no' => $r->sub_order_no, 'placed' => substr((string) $r->created_at, 0, 16), 'customer' => $r->contact_name, 'seller' => $r->seller,
            'status' => $r->status, 'payment' => $r->payment_method, 'items' => $this->m($r->items_total), 'shipping' => $this->m($r->shipping_fee), 'handling' => $this->m($r->handling_fee),
            'platform_fee' => $this->m($r->platform_fee), 'discount' => $this->m($r->discount_total), 'tax' => $this->m($r->tax_total), 'total' => $this->m($r->total), 'commission' => $this->m($r->commission_amount), 'seller_net' => $this->m($r->seller_net), 'refunded' => $this->m($r->refunded_amount),
        ])->all();

        return $this->result([
            ['order_no', 'Order'], ['share_no', 'Seller share'], ['placed', 'Placed'], ['customer', 'Customer'], ['seller', 'Seller'], ['status', 'Status'], ['payment', 'Payment'],
            ['items', 'Items'], ['shipping', 'Delivery'], ['handling', 'Handling'], ['platform_fee', 'Convenience fee'], ['discount', 'Promo discount'], ['tax', 'Tax'], ['total', 'Total'], ['commission', 'Commission'], ['seller_net', 'Seller net'], ['refunded', 'Refunded'],
        ], $data, ['items', 'shipping', 'handling', 'platform_fee', 'discount', 'tax', 'total', 'commission', 'seller_net', 'refunded']);
    }

    /**
     * What came in and what the platform keeps, day by day, on delivered shares. Net commission is the commission less
     * what was given back when a return was refunded (the same reversal the seller ledger books), so it ties to the
     * ledger and to the seller report.
     */
    private function finance(CarbonImmutable $start, CarbonImmutable $end, array $filters): array
    {
        $delivered = $this->shares($start, $end, $filters)->where('s.status', Status::Delivered->value)
            ->selectRaw('DATE(s.created_at) as day, COUNT(*) as shares, SUM(s.items_total) as items, SUM(s.shipping_fee) as shipping, SUM(s.handling_fee) as handling, SUM(s.platform_fee) as platform_fee, SUM(s.discount_total) as discount, SUM(s.tax_total) as tax,
                SUM(s.total) as total, SUM(s.commission_amount) as commission, SUM(s.seller_net) as seller_net')
            ->groupBy(DB::raw('DATE(s.created_at)'))->get()->keyBy('day');

        $reversed = $this->shares($start, $end, $filters)->join('ecommerce_return_requests as r', 'r.ecommerce_sub_order_id', '=', 's.id')->where('r.status', 'refunded')
            ->selectRaw('DATE(s.created_at) as day, SUM(r.commission_reversed) as reversed')->groupBy(DB::raw('DATE(s.created_at)'))->pluck('reversed', 'day');

        $refunded = $this->shares($start, $end, $filters)->selectRaw('DATE(s.created_at) as day, SUM(s.refunded_amount) as refunded')->groupBy(DB::raw('DATE(s.created_at)'))->pluck('refunded', 'day');

        // Cancellation fees customers paid, less what couriers were paid out of them.
        $fees = $this->shares($start, $end, $filters)->leftJoin('ecommerce_sub_order_cancellations as c', 'c.ecommerce_sub_order_id', '=', 's.id')
            ->where(fn ($w) => $w->where('s.cancellation_fee', '>', 0)->orWhere('c.driver_compensation', '>', 0))
            ->selectRaw('DATE(s.created_at) as day, SUM(s.cancellation_fee) as fees, SUM(COALESCE(c.driver_compensation, 0)) as courier')->groupBy(DB::raw('DATE(s.created_at)'))->get()->keyBy('day');

        $days = $delivered->keys()->merge($reversed->keys())->merge($refunded->keys())->merge($fees->keys())->unique()->sort()->values();
        $data = $days->map(function ($day) use ($delivered, $reversed, $refunded, $fees) {
            $d = $delivered[$day] ?? null;
            $commission = $this->m($d->commission ?? 0);
            $back = $this->m($reversed[$day] ?? 0);

            return [
                'day' => (string) $day, 'shares' => (int) ($d->shares ?? 0), 'items' => $this->m($d->items ?? 0), 'shipping' => $this->m($d->shipping ?? 0), 'handling' => $this->m($d->handling ?? 0),
                'platform_fee' => $this->m($d->platform_fee ?? 0), 'discount' => $this->m($d->discount ?? 0), 'tax' => $this->m($d->tax ?? 0), 'collected' => $this->m($d->total ?? 0), 'commission' => $commission, 'commission_reversed' => $back,
                'cancellation_fees' => $this->m($fees[$day]->fees ?? 0), 'courier_pay' => $this->m($fees[$day]->courier ?? 0),
                'net_commission' => round($commission - $back, 2),
                'platform_revenue' => round($commission - $back + $this->m($d->platform_fee ?? 0) + $this->m($fees[$day]->fees ?? 0) - $this->m($fees[$day]->courier ?? 0), 2),
                'seller_net' => $this->m($d->seller_net ?? 0), 'refunded' => $this->m($refunded[$day] ?? 0),
            ];
        })->all();

        return $this->result([
            ['day', 'Day'], ['shares', 'Delivered shares'], ['items', 'Items'], ['shipping', 'Delivery'], ['handling', 'Handling'], ['platform_fee', 'Convenience fee'], ['discount', 'Promo discount (seller-funded)'], ['tax', 'Tax'], ['collected', 'Collected'],
            ['commission', 'Commission'], ['commission_reversed', 'Commission given back (returns)'], ['net_commission', 'Net commission'],
            ['cancellation_fees', 'Cancellation fees kept'], ['courier_pay', 'Paid to couriers for cancellations'], ['platform_revenue', 'Platform revenue (commission + fees)'], ['seller_net', 'Seller earnings'], ['refunded', 'Refunded to customers'],
        ], $data, ['shares', 'items', 'shipping', 'handling', 'platform_fee', 'discount', 'tax', 'collected', 'commission', 'commission_reversed', 'net_commission', 'cancellation_fees', 'courier_pay', 'platform_revenue', 'seller_net', 'refunded']);
    }

    /** Money given back to customers, by why: cancelled, rejected, not confirmed in time, failed delivery, returns. */
    private function refunds(CarbonImmutable $start, CarbonImmutable $end, array $filters): array
    {
        $kinds = [
            'cancelled_by_customer' => ['Cancelled by the customer', fn ($q) => $q->where('s.status', Status::Cancelled->value)->where('s.cancelled_by', 'customer')],
            'cancelled_other' => ['Cancelled by the seller, admin or system', fn ($q) => $q->where('s.status', Status::Cancelled->value)->where(fn ($w) => $w->whereNull('s.cancelled_by')->orWhere('s.cancelled_by', '!=', 'customer'))],
            'rejected' => ['Rejected by the seller', fn ($q) => $q->where('s.status', Status::SellerRejected->value)],
            'expired' => ['Not confirmed in time', fn ($q) => $q->where('s.status', Status::Expired->value)],
            'failed_delivery' => ['Delivery failed, lost or no courier', fn ($q) => $q->whereIn('s.status', [Status::DeliveryFailed->value, Status::ReturningToSeller->value, Status::ReturnedToSeller->value, Status::CourierUnavailable->value])],
        ];

        $data = [];
        foreach ($kinds as $key => [$label, $scope]) {
            $r = $scope($this->shares($start, $end, $filters))->selectRaw('COUNT(*) as n, SUM(s.refunded_amount) as amount, SUM(s.cancellation_fee) as fees')->first();
            $data[] = ['kind' => $label, 'count' => (int) ($r->n ?? 0), 'refunded' => $this->m($r->amount ?? 0), 'fees' => $this->m($r->fees ?? 0)];
        }

        $returns = $this->shares($start, $end, $filters)->join('ecommerce_return_requests as r', 'r.ecommerce_sub_order_id', '=', 's.id')->where('r.status', 'refunded')
            ->selectRaw('COUNT(*) as n, SUM(r.refund_amount) as amount')->first();
        $data[] = ['kind' => 'Returns refunded', 'count' => (int) ($returns->n ?? 0), 'refunded' => $this->m($returns->amount ?? 0), 'fees' => 0.0];

        $open = $this->shares($start, $end, $filters)->join('ecommerce_return_requests as r', 'r.ecommerce_sub_order_id', '=', 's.id')->whereNotIn('r.status', ['refunded'])->count();
        $result = $this->result([['kind', 'Reason'], ['count', 'Shares / returns'], ['refunded', 'Refunded to customers'], ['fees', 'Cancellation fee kept']], $data, ['count', 'refunded', 'fees']);
        $result['totals']['returns_not_refunded'] = (int) $open;

        return $result;
    }

    private function sales(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $dead = "'".implode("','", self::DEAD)."'";
        $rows = DB::table('ecommerce_sub_orders')
            ->whereBetween('created_at', [$start, $end])->where('status', '!=', Status::PendingPayment->value)
            ->selectRaw("DATE(created_at) as day, COUNT(*) as orders,
                SUM(CASE WHEN status NOT IN ($dead) THEN total ELSE 0 END) as gmv,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = 'delivered' THEN total ELSE 0 END) as delivered_gmv,
                SUM(CASE WHEN status = 'delivered' THEN commission_amount ELSE 0 END) as commission,
                SUM(refunded_amount) as refunded,
                SUM(CASE WHEN status IN ('seller_rejected','cancelled','expired') THEN 1 ELSE 0 END) as failed")
            ->groupBy(DB::raw('DATE(created_at)'))->orderBy('day')->get();

        $returns = DB::table('ecommerce_return_requests')->whereBetween('created_at', [$start, $end])->selectRaw('DATE(created_at) as day, COUNT(*) as n')->groupBy(DB::raw('DATE(created_at)'))->pluck('n', 'day');

        $data = $rows->map(fn ($r) => [
            'day' => (string) $r->day, 'orders' => (int) $r->orders, 'failed' => (int) $r->failed, 'gmv' => $this->m($r->gmv), 'delivered' => (int) $r->delivered,
            'delivered_gmv' => $this->m($r->delivered_gmv), 'commission' => $this->m($r->commission), 'refunded' => $this->m($r->refunded), 'returns' => (int) ($returns[$r->day] ?? 0),
        ])->all();

        return $this->result([
            ['day', 'Day'], ['orders', 'Orders'], ['failed', 'Rejected / cancelled'], ['gmv', 'GMV'], ['delivered', 'Delivered'], ['delivered_gmv', 'Delivered value'],
            ['commission', 'Commission'], ['refunded', 'Refunded'], ['returns', 'Returns asked'],
        ], $data, ['orders', 'failed', 'gmv', 'delivered', 'delivered_gmv', 'commission', 'refunded', 'returns']);
    }

    private function sellers(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $dead = "'".implode("','", self::DEAD)."'";
        $rows = DB::table('ecommerce_sub_orders as s')->join('ecommerce_stores as st', 'st.id', '=', 's.ecommerce_store_id')
            ->whereBetween('s.created_at', [$start, $end])->where('s.status', '!=', Status::PendingPayment->value)
            ->selectRaw("st.id, st.name, COUNT(*) as orders,
                SUM(CASE WHEN s.status NOT IN ($dead) THEN s.total ELSE 0 END) as gmv,
                SUM(CASE WHEN s.status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN s.status = 'delivered' THEN s.commission_amount ELSE 0 END) as commission,
                SUM(CASE WHEN s.status = 'delivered' THEN s.seller_net ELSE 0 END) as seller_net,
                SUM(s.refunded_amount) as refunded")
            ->groupBy('st.id', 'st.name')->orderByDesc('gmv')->get();
        $returns = DB::table('ecommerce_return_requests')->whereBetween('created_at', [$start, $end])->selectRaw('ecommerce_store_id, COUNT(*) as n')->groupBy('ecommerce_store_id')->pluck('n', 'ecommerce_store_id');
        $ledger = app(EcommerceSellerLedgerService::class);

        $data = $rows->map(function ($r) use ($returns, $ledger) {
            $s = $ledger->summary((int) $r->id);

            return [
                'seller' => $r->name, 'orders' => (int) $r->orders, 'gmv' => $this->m($r->gmv), 'delivered' => (int) $r->delivered, 'commission' => $this->m($r->commission),
                'seller_net' => $this->m($r->seller_net), 'refunded' => $this->m($r->refunded), 'returns' => (int) ($returns[$r->id] ?? 0),
                'owed_now' => $s['balance'], 'paid_out' => $s['paid_out'],
            ];
        })->all();

        return $this->result([
            ['seller', 'Seller'], ['orders', 'Orders'], ['gmv', 'GMV'], ['delivered', 'Delivered'], ['commission', 'Commission'], ['seller_net', 'Seller earnings (delivered)'],
            ['refunded', 'Refunded'], ['returns', 'Returns asked'], ['owed_now', 'Owed now (all time)'], ['paid_out', 'Paid out (all time)'],
        ], $data, ['orders', 'gmv', 'delivered', 'commission', 'seller_net', 'refunded', 'returns', 'owed_now', 'paid_out']);
    }

    private function categories(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = DB::table('ecommerce_sub_order_items as i')->join('ecommerce_sub_orders as s', 's.id', '=', 'i.ecommerce_sub_order_id')
            ->leftJoin('ecommerce_categories as c', 'c.id', '=', 'i.ecommerce_category_id')
            ->whereBetween('s.created_at', [$start, $end])->where('s.status', Status::Delivered->value)
            ->selectRaw('COALESCE(c.name, \'(removed category)\') as category, SUM(i.quantity) as units, SUM(i.line_total) as revenue, SUM(ROUND(i.line_total * i.commission_percent / 100, 2)) as commission')
            ->groupBy(DB::raw('COALESCE(c.name, \'(removed category)\')'))->orderByDesc('revenue')->get();

        $data = $rows->map(fn ($r) => ['category' => $r->category, 'units' => (int) $r->units, 'revenue' => $this->m($r->revenue), 'commission' => $this->m($r->commission)])->all();

        return $this->result([['category', 'Category'], ['units', 'Units sold'], ['revenue', 'Item revenue'], ['commission', 'Commission']], $data, ['units', 'revenue', 'commission']);
    }

    private function payouts(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = EcommerceSellerPayout::query()->with('store:id,name')->whereBetween('created_at', [$start, $end])->orderBy('id')->get();
        $data = $rows->map(fn ($p) => [
            'payout_no' => $p->payout_no, 'seller' => $p->store?->name, 'created' => $p->created_at?->toDateString(), 'status' => $p->status,
            'amount' => $this->m($p->amount), 'lines' => (int) $p->entry_count, 'reference' => $p->reference_no, 'paid_on' => $p->paid_at?->toDateString(),
        ])->all();

        $result = $this->result([
            ['payout_no', 'Payout'], ['seller', 'Seller'], ['created', 'Built on'], ['status', 'Status'], ['amount', 'Amount'], ['lines', 'Lines'], ['reference', 'Reference'], ['paid_on', 'Paid on'],
        ], $data, ['amount', 'lines']);

        // The books must close: everything on the ledger is either in a paid batch, in a pending batch or still owed.
        $all = (float) EcommerceSellerLedgerEntry::query()->sum('amount');
        $paid = (float) EcommerceSellerLedgerEntry::query()->whereIn('payout_id', EcommerceSellerPayout::query()->where('status', 'paid')->select('id'))->sum('amount');
        $pending = (float) EcommerceSellerLedgerEntry::query()->whereIn('payout_id', EcommerceSellerPayout::query()->where('status', 'pending')->select('id'))->sum('amount');
        $result['totals']['ledger'] = ['all_time_total' => round($all, 2), 'paid' => round($paid, 2), 'in_pending_batches' => round($pending, 2), 'owed_not_yet_batched' => round($all - $paid - $pending, 2)];

        return $result;
    }

    // ------------------------------------------------------------------ helpers

    /** @param  array<int, array{0: string, 1: string}>  $columns */
    private function result(array $columns, array $rows, array $sumKeys): array
    {
        $totals = [];
        foreach ($sumKeys as $k) {
            $totals[$k] = round(array_sum(array_map(fn ($r) => (float) $r[$k], $rows)), 2);
        }

        return ['columns' => array_map(fn ($c) => ['key' => $c[0], 'label' => $c[1]], $columns), 'rows' => $rows, 'totals' => $totals];
    }

    private function m(mixed $v): float
    {
        return round((float) $v, 2);
    }
}
