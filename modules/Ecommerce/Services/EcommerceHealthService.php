<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Enums\EcommerceReturnStatus as ReturnStatus;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Models\EcommerceSellerLedgerEntry;
use Modules\Ecommerce\Models\EcommerceSellerPayout;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-Health
 *
 * Read-only checks for things that should never stay wrong: shares and returns stuck on a courier, stock reservations
 * that no open order explains, refunds that do not add up, delivered orders with no earnings credit, payouts nobody paid.
 * `run()` reports; `fix()` repairs only what is safe to repair automatically (recount reservations, post a missed sale
 * credit, create a missing courier job). Everything else is left for a person.
 *
 * Each finding: code, severity (warning|critical), count, up to 10 sample ids, fixable.
 */
class EcommerceHealthService
{
    public const CACHE_KEY = 'ecommerce_health_last';

    public function __construct(
        private readonly EcommerceSellerLedgerService $ledger,
        private readonly EcommerceCourierService $courier,
        private readonly EcommerceReturnCourierService $returnCourier,
    ) {
    }

    /** @return array{checked_at: string, ok: bool, findings: array<int, array<string, mixed>>} */
    public function run(): array
    {
        $findings = array_values(array_filter([
            $this->packedWithoutJob(),
            $this->courierStuck(),
            $this->returnApprovedWithoutJob(),
            $this->returnPickupStuck(),
            $this->returnsWithSupport(),
            $this->reservationDrift(),
            $this->refundTotalsMismatch(),
            $this->deliveredWithoutCredit(),
            $this->saleCreditMismatch(),
            $this->ratingDrift(),
            $this->payoutsWaiting(),
            $this->unpaidOverdue(),
        ]));

        $report = ['checked_at' => now()->toIso8601String(), 'ok' => $findings === [], 'findings' => $findings];
        cache()->put(self::CACHE_KEY, $report, now()->addDays(2));

        return $report;
    }

    /** Last report without re-running the checks (the admin dashboard banner). */
    public function last(): ?array
    {
        return cache()->get(self::CACHE_KEY);
    }

    /**
     * Repair the safe findings, then re-run the checks.
     *
     * @return array{fixed: array<string, int>, report: array<string, mixed>}
     */
    public function fix(): array
    {
        $fixed = ['reservations_recounted' => 0, 'sale_credits_posted' => 0, 'courier_jobs_started' => 0, 'return_pickups_started' => 0];

        foreach (array_keys($this->drift()) as $variantId) {
            $fixed['reservations_recounted'] += $this->recount((int) $variantId) ? 1 : 0;
        }
        $fixed['sale_credits_posted'] = $this->ledger->backfillSales();

        foreach ($this->ids($this->packedWithoutJobQuery()) as $id) {
            if ($this->courier->handoff((int) $id)?->courier_order_id) {
                $fixed['courier_jobs_started']++;
            }
        }
        foreach ($this->ids($this->returnApprovedWithoutJobQuery()) as $id) {
            if ($this->returnCourier->handoff((int) $id)?->courier_order_id) {
                $fixed['return_pickups_started']++;
            }
        }

        return ['fixed' => $fixed, 'report' => $this->run()];
    }

    // ------------------------------------------------------------------ checks

    private function packedWithoutJobQuery()
    {
        return EcommerceSubOrder::query()->where('status', Status::Packed->value)->whereNull('courier_order_id')
            ->where('packed_at', '<=', now()->subMinutes(10));
    }

    private function packedWithoutJob(): ?array
    {
        if (! EcommerceCourierService::enabled()) {
            return null;
        }

        return $this->finding('packed_without_courier_job', 'critical', $this->packedWithoutJobQuery(), true);
    }

    private function courierStuck(): ?array
    {
        $minutes = max(EcommerceCourierService::poolMinutes() * 2, 60);
        $q = EcommerceSubOrder::query()->where(fn ($w) => $w
            ->where('status', Status::CourierUnavailable->value)
            ->orWhere(fn ($x) => $x->where('status', Status::AwaitingCourier->value)->where('handed_off_at', '<=', now()->subMinutes($minutes))));

        return $this->finding('shares_waiting_for_courier', 'critical', $q, false);
    }

    private function returnApprovedWithoutJobQuery()
    {
        return EcommerceReturnRequest::query()->where('status', ReturnStatus::Approved->value)->whereNull('courier_order_id')
            ->whereNull('pickup_unavailable_at')->where('updated_at', '<=', now()->subMinutes(10));
    }

    private function returnApprovedWithoutJob(): ?array
    {
        if (! EcommerceCourierService::enabled()) {
            return null;
        }

        return $this->finding('returns_approved_without_pickup_job', 'critical', $this->returnApprovedWithoutJobQuery(), true);
    }

    private function returnPickupStuck(): ?array
    {
        $q = EcommerceReturnRequest::query()->where(fn ($w) => $w
            ->where(fn ($x) => $x->where('status', ReturnStatus::Approved->value)->whereNotNull('pickup_unavailable_at'))
            ->orWhere(fn ($x) => $x->where('status', ReturnStatus::PickedUp->value)->where('picked_up_at', '<=', now()->subDays(2))));

        return $this->finding('returns_stuck_in_transit', 'warning', $q, false);
    }

    private function returnsWithSupport(): ?array
    {
        return $this->finding('returns_waiting_for_support', 'warning', EcommerceReturnRequest::query()->where('status', ReturnStatus::Disputed->value)->where('updated_at', '<=', now()->subDay()), false);
    }

    /** @return array<int, array{reserved: int, expected: int}> variant id => counts, only where they differ */
    private function drift(): array
    {
        // Stock is held from placement until the seller packs it; every share before "packed" explains some reservation.
        $held = [Status::PendingPayment->value, Status::Placed->value, Status::SellerConfirmed->value];
        $expected = DB::table('ecommerce_sub_order_items as i')
            ->join('ecommerce_sub_orders as s', 's.id', '=', 'i.ecommerce_sub_order_id')
            ->whereIn('s.status', $held)->whereNotNull('i.ecommerce_product_variant_id')
            ->groupBy('i.ecommerce_product_variant_id')
            ->selectRaw('i.ecommerce_product_variant_id as variant_id, SUM(i.quantity) as qty')
            ->pluck('qty', 'variant_id');

        $out = [];
        foreach (DB::table('ecommerce_product_variants')->select('id', 'reserved_qty')->get() as $v) {
            $want = (int) ($expected[$v->id] ?? 0);
            if ((int) $v->reserved_qty !== $want) {
                $out[$v->id] = ['reserved' => (int) $v->reserved_qty, 'expected' => $want];
            }
        }

        return $out;
    }

    private function reservationDrift(): ?array
    {
        $drift = $this->drift();
        if ($drift === []) {
            return null;
        }

        return ['code' => 'stock_reservation_drift', 'severity' => 'critical', 'count' => count($drift), 'samples' => array_slice(array_keys($drift), 0, 10), 'fixable' => true, 'detail' => array_slice($drift, 0, 10, true)];
    }

    private function recount(int $variantId): bool
    {
        return DB::transaction(function () use ($variantId) {
            $row = DB::table('ecommerce_product_variants')->where('id', $variantId)->lockForUpdate()->first();
            if (! $row) {
                return false;
            }
            $want = (int) DB::table('ecommerce_sub_order_items as i')->join('ecommerce_sub_orders as s', 's.id', '=', 'i.ecommerce_sub_order_id')
                ->where('i.ecommerce_product_variant_id', $variantId)
                ->whereIn('s.status', [Status::PendingPayment->value, Status::Placed->value, Status::SellerConfirmed->value])->sum('i.quantity');
            if ((int) $row->reserved_qty === $want) {
                return false;
            }
            DB::table('ecommerce_product_variants')->where('id', $variantId)->update(['reserved_qty' => $want]);

            return true;
        });
    }

    private function refundTotalsMismatch(): ?array
    {
        $rows = DB::table('ecommerce_orders as o')
            ->leftJoin(DB::raw('(select ecommerce_order_id, SUM(refunded_amount) as shares from ecommerce_sub_orders group by ecommerce_order_id) s'), 's.ecommerce_order_id', '=', 'o.id')
            ->whereRaw('ABS(COALESCE(o.refunded_total, 0) - COALESCE(s.shares, 0)) > 0.01')
            ->limit(10)->pluck('o.id');

        return $rows->isEmpty() ? null : ['code' => 'refund_totals_mismatch', 'severity' => 'critical', 'count' => $rows->count(), 'samples' => $rows->all(), 'fixable' => false];
    }

    private function deliveredWithoutCreditQuery()
    {
        return EcommerceSubOrder::query()->where('status', Status::Delivered->value)->whereNotNull('delivered_at')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ecommerce_seller_ledger')->whereColumn('ecommerce_seller_ledger.ecommerce_sub_order_id', 'ecommerce_sub_orders.id')->where('type', EcommerceSellerLedgerEntry::SALE));
    }

    private function deliveredWithoutCredit(): ?array
    {
        return $this->finding('delivered_without_sale_credit', 'critical', $this->deliveredWithoutCreditQuery(), true);
    }

    private function saleCreditMismatch(): ?array
    {
        $ids = DB::table('ecommerce_seller_ledger as l')->join('ecommerce_sub_orders as s', 's.id', '=', 'l.ecommerce_sub_order_id')
            ->where('l.type', EcommerceSellerLedgerEntry::SALE)->whereRaw('ABS(l.amount - s.seller_net) > 0.01')->limit(10)->pluck('s.id');

        return $ids->isEmpty() ? null : ['code' => 'sale_credit_differs_from_seller_net', 'severity' => 'critical', 'count' => $ids->count(), 'samples' => $ids->all(), 'fixable' => false];
    }

    /** Product averages and counts that differ from the published reviews behind them. */
    private function ratingDrift(): ?array
    {
        $ids = DB::table('ecommerce_products as p')
            ->leftJoin(DB::raw("(select ecommerce_product_id, count(*) as n, avg(rating) as a from ecommerce_reviews where status = 'published' group by ecommerce_product_id) r"), 'r.ecommerce_product_id', '=', 'p.id')
            ->whereRaw('p.rating_count <> COALESCE(r.n, 0) OR ABS(p.rating_avg - COALESCE(r.a, 0)) > 0.01')->limit(10)->pluck('p.id');

        return $ids->isEmpty() ? null : ['code' => 'product_rating_drift', 'severity' => 'warning', 'count' => $ids->count(), 'samples' => $ids->all(), 'fixable' => false];
    }

    private function payoutsWaiting(): ?array
    {
        return $this->finding('payouts_waiting_too_long', 'warning', EcommerceSellerPayout::query()->where('status', EcommerceSellerPayout::PENDING)->where('created_at', '<=', now()->subDays(14)), false);
    }

    private function unpaidOverdue(): ?array
    {
        $q = EcommerceSubOrder::query()->where('status', Status::PendingPayment->value)->whereHas('order', fn ($o) => $o->where('payment_expires_at', '<=', now()->subMinutes(30)));

        return $this->finding('unpaid_orders_past_their_window', 'warning', $q, false);
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<int, int|string> */
    private function ids($query): array
    {
        return (clone $query)->orderBy('id')->limit(200)->pluck('id')->all();
    }

    private function finding(string $code, string $severity, $query, bool $fixable): ?array
    {
        $count = (clone $query)->count();
        if ($count === 0) {
            return null;
        }

        return ['code' => $code, 'severity' => $severity, 'count' => $count, 'samples' => (clone $query)->orderBy('id')->limit(10)->pluck('id')->all(), 'fixable' => $fixable];
    }
}
