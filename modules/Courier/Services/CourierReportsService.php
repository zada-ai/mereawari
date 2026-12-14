<?php

namespace Modules\Courier\Services;

use App\Models\Admin\Driver;
use App\Models\Admin\Zone;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Modules\Courier\Models\CourierDispute;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierOrderRating;

/**
 * @group Courier-Service-Reports
 *
 * The admin reports hub: orders, finance (by day), drivers, goods-cash payouts, cancellations and problem reports,
 * for a date range, as a preview (first rows plus totals) or in full for export.
 *
 * Every report returns `columns` (key + label, in order), `summary` (totals over the whole range, not just the
 * rows shown), `rows` and `total`. Jobs are counted by the day they were placed; money figures are the job's own
 * (a return job is its own job with its own fee).
 */
class CourierReportsService
{
    public const TYPES = ['orders', 'finance', 'drivers', 'payouts', 'cancellations', 'problems'];

    public const PRESETS = ['today', '7d', '30d', 'mtd', 'custom'];

    /** @param  array<string, mixed>  $input */
    public function normalizeFilters(array $input): array
    {
        $preset = in_array($input['preset'] ?? null, self::PRESETS, true) ? $input['preset'] : '7d';
        $today = Carbon::today();

        [$from, $to] = match ($preset) {
            'today' => [$today->copy(), $today->copy()],
            '30d' => [$today->copy()->subDays(29), $today->copy()],
            'mtd' => [$today->copy()->startOfMonth(), $today->copy()],
            'custom' => [$this->date($input['date_from'] ?? null) ?? $today->copy()->subDays(6), $this->date($input['date_to'] ?? null) ?? $today->copy()],
            default => [$today->copy()->subDays(6), $today->copy()],
        };
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [
            'preset' => $preset,
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'zone_id' => ! empty($input['zone_id']) ? (string) $input['zone_id'] : null,
            'status' => ! empty($input['status']) ? (string) $input['status'] : null,
            'payment_method' => ! empty($input['payment_method']) ? (string) $input['payment_method'] : null,
            'channel' => ! empty($input['channel']) ? (string) $input['channel'] : null,
        ];
    }

    /** @return array{zones: list<array{id: string, name: string}>} */
    public function filterOptions(): array
    {
        return [
            'zones' => Zone::query()->orderBy('name')->get(['id', 'name'])->map(fn ($z) => ['id' => (string) $z->id, 'name' => $z->name])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  from normalizeFilters()
     * @param  ?int  $limit  rows to return; null = all (export). Totals always cover everything.
     * @return array{columns: list<array{key: string, label: string}>, summary: array<string, mixed>, rows: list<array<string, mixed>>, total: int}
     */
    public function build(string $type, array $filters, ?int $limit = 50): array
    {
        return match ($type) {
            'orders' => $this->orders($filters, $limit),
            'finance' => $this->finance($filters),
            'drivers' => $this->drivers($filters, $limit),
            'payouts' => $this->payouts($filters, $limit),
            'cancellations' => $this->cancellations($filters, $limit),
            'problems' => $this->problems($filters, $limit),
            default => throw new \InvalidArgumentException("Unknown report type [$type]"),
        };
    }

    // ---- reports ---------------------------------------------------------------------------

    private function orders(array $f, ?int $limit): array
    {
        $zones = $this->zoneNames();
        $rows = [];
        $total = 0;
        $s = ['jobs' => 0, 'completed' => 0, 'gmv' => 0.0, 'discounts' => 0.0, 'tax' => 0.0, 'driver_earnings' => 0.0, 'platform_share' => 0.0, 'tips' => 0.0];

        foreach ($this->scoped($f)->with(['user:id,name', 'driver:id,name'])->orderBy('created_at')->cursor() as $o) {
            $total++;
            $s['jobs']++;
            if ($o->status === 'completed') {
                $s['completed']++;
                $s['gmv'] += (float) $o->total_price;
                $s['driver_earnings'] += (float) $o->driver_amount;
                $s['platform_share'] += (float) $o->platform_amount;
                $s['tips'] += $this->tip($o);
            }
            $s['discounts'] += (float) $o->discount;
            $s['tax'] += (float) $o->service_tax;

            if ($limit === null || count($rows) < $limit) {
                $rows[] = [
                    'order_no' => $o->order_no,
                    'created_at' => $o->created_at?->toDateTimeString(),
                    'status' => $o->status,
                    'channel' => $o->channel,
                    'service_level' => $o->service_level,
                    'zone' => $zones[$o->zone_id] ?? '',
                    'customer' => $o->user?->name ?? '',
                    'driver' => $o->driver?->name ?? '',
                    'payment_method' => $o->payment_method,
                    'is_paid' => $o->is_paid ? 'yes' : 'no',
                    'distance_km' => round((float) $o->distance_km, 2),
                    'fare' => round((float) $o->base_fare + (float) $o->distance_fare + (float) $o->extra_stop_fare + (float) $o->size_fare + (float) $o->surcharge, 2),
                    'discount' => round((float) $o->discount, 2),
                    'service_tax' => round((float) $o->service_tax, 2),
                    'total_price' => round((float) $o->total_price, 2),
                    'driver_amount' => round((float) $o->driver_amount, 2),
                    'platform_amount' => round((float) $o->platform_amount, 2),
                    'tip' => round($this->tip($o), 2),
                    'return_job' => $o->return_of_order_id ? 'yes' : 'no',
                ];
            }
        }

        return [
            'columns' => $this->columns([
                'order_no' => 'Order', 'created_at' => 'Placed', 'status' => 'Status', 'channel' => 'Channel', 'service_level' => 'Speed',
                'zone' => 'Zone', 'customer' => 'Customer', 'driver' => 'Driver', 'payment_method' => 'Payment', 'is_paid' => 'Paid',
                'distance_km' => 'Km', 'fare' => 'Fare', 'discount' => 'Discount', 'service_tax' => 'Tax', 'total_price' => 'Total',
                'driver_amount' => 'Driver earns', 'platform_amount' => 'Platform share', 'tip' => 'Tip', 'return_job' => 'Return job',
            ]),
            'summary' => $this->round($s),
            'rows' => $rows,
            'total' => $total,
        ];
    }

    private function finance(array $f): array
    {
        $days = [];
        foreach ($this->scoped($f)->orderBy('created_at')->cursor() as $o) {
            $day = $o->created_at?->toDateString() ?? '';
            $d = &$days[$day];
            $d ??= ['day' => $day, 'jobs' => 0, 'completed' => 0, 'gmv' => 0.0, 'discounts' => 0.0, 'tax' => 0.0, 'driver_earnings' => 0.0, 'platform_share' => 0.0, 'tips' => 0.0, 'callout_fees' => 0.0, 'cancellation_fees' => 0.0, 'refunds' => 0.0];

            $d['jobs']++;
            $d['discounts'] += (float) $o->discount;
            if ($o->status === 'completed') {
                $d['completed']++;
                $d['gmv'] += (float) $o->total_price;
                $d['tax'] += (float) $o->service_tax;
                $d['driver_earnings'] += (float) $o->driver_amount;
                $d['platform_share'] += (float) $o->platform_amount;
                $d['tips'] += $this->tip($o);
                $d['refunds'] += $o->partial_refund_status === 'paid' ? (float) $o->partial_refund_amount : 0.0;
            }
            $d['callout_fees'] += (float) $o->callout_fee;
            $d['cancellation_fees'] += (float) $o->cancellation_fee;
            unset($d);
        }
        ksort($days);
        $rows = array_map(fn ($d) => $this->round($d), array_values($days));

        $s = [];
        foreach (['jobs', 'completed', 'gmv', 'discounts', 'tax', 'driver_earnings', 'platform_share', 'tips', 'callout_fees', 'cancellation_fees', 'refunds'] as $k) {
            $s[$k] = array_sum(array_column($rows, $k));
        }

        return [
            'columns' => $this->columns([
                'day' => 'Day', 'jobs' => 'Jobs placed', 'completed' => 'Delivered', 'gmv' => 'Delivered value', 'discounts' => 'Discounts', 'tax' => 'Tax',
                'driver_earnings' => 'Driver earnings', 'platform_share' => 'Platform share', 'tips' => 'Tips', 'callout_fees' => 'Call-out fees',
                'cancellation_fees' => 'Cancellation fees', 'refunds' => 'Refunded for undelivered parcels',
            ]),
            'summary' => $this->round($s),
            'rows' => $rows,
            'total' => count($rows),
        ];
    }

    private function drivers(array $f, ?int $limit): array
    {
        $by = [];
        foreach ($this->scoped($f)->whereNotNull('claimed_by_driver_id')->orderBy('created_at')->cursor() as $o) {
            $d = &$by[$o->claimed_by_driver_id];
            $d ??= ['driver_id' => $o->claimed_by_driver_id, 'jobs' => 0, 'delivered' => 0, 'failed' => 0, 'cancelled' => 0, 'cash_jobs' => 0, 'earnings' => 0.0, 'tips' => 0.0, 'callout_fees' => 0.0];
            $d['jobs']++;
            match ($o->status) {
                'completed' => $d['delivered']++,
                'cancelled' => $d['cancelled']++,
                'failed' => $d['failed']++,
                default => null,
            };
            if ($o->status === 'completed') {
                $d['earnings'] += (float) $o->driver_amount;
                $d['tips'] += $this->tip($o);
                $d['cash_jobs'] += $o->payment_method === 'cash' ? 1 : 0;
            }
            $d['callout_fees'] += (float) $o->callout_fee;
            unset($d);
        }

        $names = Driver::query()->whereIn('id', array_keys($by))->pluck('name', 'id');
        $ratings = CourierOrderRating::query()->where('skipped', false)->whereIn('driver_id', array_keys($by))
            ->selectRaw('driver_id, avg(rating) as average')->groupBy('driver_id')->pluck('average', 'driver_id');

        $rows = [];
        foreach ($by as $id => $d) {
            $rows[] = $this->round([
                'driver' => $names[$id] ?? ('#'.$id),
                'jobs' => $d['jobs'], 'delivered' => $d['delivered'], 'failed' => $d['failed'], 'cancelled' => $d['cancelled'],
                'success_rate' => $d['jobs'] > 0 ? round($d['delivered'] / $d['jobs'] * 100, 1) : 0,
                'cash_jobs' => $d['cash_jobs'], 'earnings' => $d['earnings'], 'tips' => $d['tips'], 'callout_fees' => $d['callout_fees'],
                'rating' => isset($ratings[$id]) ? round((float) $ratings[$id], 2) : null,
            ]);
        }
        usort($rows, fn ($a, $b) => $b['earnings'] <=> $a['earnings']);

        $s = [
            'drivers' => count($rows),
            'jobs' => array_sum(array_column($rows, 'jobs')),
            'delivered' => array_sum(array_column($rows, 'delivered')),
            'earnings' => array_sum(array_column($rows, 'earnings')),
            'tips' => array_sum(array_column($rows, 'tips')),
        ];

        return [
            'columns' => $this->columns([
                'driver' => 'Driver', 'jobs' => 'Jobs', 'delivered' => 'Delivered', 'failed' => 'Failed', 'cancelled' => 'Cancelled',
                'success_rate' => 'Delivered %', 'cash_jobs' => 'Cash jobs', 'earnings' => 'Earnings', 'tips' => 'Tips', 'callout_fees' => 'Call-out fees', 'rating' => 'Avg rating',
            ]),
            'summary' => $this->round($s),
            'rows' => $limit === null ? $rows : array_slice($rows, 0, $limit),
            'total' => count($rows),
        ];
    }

    private function payouts(array $f, ?int $limit): array
    {
        $rows = [];
        $total = 0;
        $s = ['jobs' => 0, 'amount' => 0.0, 'paid' => 0.0, 'pending' => 0.0];

        foreach ($this->scoped($f)->whereNotNull('cod_payout_status')->with('user:id,name')->orderBy('created_at')->cursor() as $o) {
            $total++;
            $amount = (float) $o->cod_payout_amount;
            $s['jobs']++;
            $s['amount'] += $amount;
            $o->cod_payout_status === 'paid' ? $s['paid'] += $amount : $s['pending'] += $amount;

            if ($limit === null || count($rows) < $limit) {
                $rows[] = [
                    'order_no' => $o->order_no,
                    'created_at' => $o->created_at?->toDateTimeString(),
                    'sender' => $o->user?->name ?? '',
                    'goods_cash' => round((float) $o->cod_amount, 2),
                    'payout_amount' => round($amount, 2),
                    'status' => $o->cod_payout_status,
                    'due_at' => $o->cod_payout_due_at?->toDateTimeString() ?? '',
                    'paid_out_at' => $o->cod_paid_out_at?->toDateTimeString() ?? '',
                ];
            }
        }

        return [
            'columns' => $this->columns([
                'order_no' => 'Order', 'created_at' => 'Placed', 'sender' => 'Sender', 'goods_cash' => 'Goods cash collected',
                'payout_amount' => 'Payout', 'status' => 'Status', 'due_at' => 'Due', 'paid_out_at' => 'Paid out',
            ]),
            'summary' => $this->round($s),
            'rows' => $rows,
            'total' => $total,
        ];
    }

    private function cancellations(array $f, ?int $limit): array
    {
        $rows = [];
        $total = 0;
        $s = ['cancelled' => 0, 'by_customer' => 0, 'by_dispatcher' => 0, 'by_system' => 0, 'fees_charged' => 0.0, 'callout_fees' => 0.0];

        foreach ($this->scoped($f)->where('status', 'cancelled')->with(['user:id,name', 'driver:id,name'])->orderBy('created_at')->cursor() as $o) {
            $total++;
            $s['cancelled']++;
            $key = 'by_'.($o->cancelled_by ?: 'system');
            if (array_key_exists($key, $s)) {
                $s[$key]++;
            }
            $s['fees_charged'] += (float) $o->cancellation_fee;
            $s['callout_fees'] += (float) $o->callout_fee;

            if ($limit === null || count($rows) < $limit) {
                $rows[] = [
                    'order_no' => $o->order_no,
                    'created_at' => $o->created_at?->toDateTimeString(),
                    'cancelled_at' => $o->cancelled_at?->toDateTimeString() ?? '',
                    'cancelled_by' => $o->cancelled_by ?? '',
                    'reason' => $o->cancellation_reason_code ?? '',
                    'note' => $o->cancellation_note ?? '',
                    'customer' => $o->user?->name ?? '',
                    'driver' => $o->driver?->name ?? '',
                    'payment_method' => $o->payment_method,
                    'total_price' => round((float) $o->total_price, 2),
                    'cancellation_fee' => round((float) $o->cancellation_fee, 2),
                    'callout_fee' => round((float) $o->callout_fee, 2),
                ];
            }
        }

        return [
            'columns' => $this->columns([
                'order_no' => 'Order', 'created_at' => 'Placed', 'cancelled_at' => 'Cancelled', 'cancelled_by' => 'By', 'reason' => 'Reason', 'note' => 'Note',
                'customer' => 'Customer', 'driver' => 'Driver', 'payment_method' => 'Payment', 'total_price' => 'Job total',
                'cancellation_fee' => 'Fee charged', 'callout_fee' => 'Call-out fee paid',
            ]),
            'summary' => $this->round($s),
            'rows' => $rows,
            'total' => $total,
        ];
    }

    private function problems(array $f, ?int $limit): array
    {
        $rows = [];
        $total = 0;
        $s = ['reports' => 0, 'open' => 0, 'approved' => 0, 'declined' => 0, 'refunded' => 0.0, 'charged_to_drivers' => 0.0];

        $query = CourierDispute::query()
            ->with(['order:id,order_no,payment_method,zone_id', 'user:id,name', 'driver:id,name'])
            ->whereDate('created_at', '>=', $f['date_from'])->whereDate('created_at', '<=', $f['date_to'])
            ->when($f['zone_id'], fn ($q, $z) => $q->whereHas('order', fn ($o) => $o->where('zone_id', $z)))
            ->when($f['payment_method'], fn ($q, $m) => $q->whereHas('order', fn ($o) => $o->where('payment_method', $m)))
            ->when($f['status'], fn ($q, $st) => $q->where('status', $st))
            ->orderBy('created_at');

        foreach ($query->cursor() as $d) {
            $total++;
            $s['reports']++;
            $s[$d->status === 'rejected' ? 'declined' : $d->status]++;
            if ($d->status === 'approved') {
                $s['refunded'] += (float) $d->resolution_amount;
                $s['charged_to_drivers'] += $d->driver_charged ? (float) $d->resolution_amount : 0.0;
            }
            if ($limit === null || count($rows) < $limit) {
                $rows[] = [
                    'order_no' => $d->order?->order_no ?? '',
                    'reported_at' => $d->created_at?->toDateTimeString(),
                    'customer' => $d->user?->name ?? '',
                    'driver' => $d->driver?->name ?? '',
                    'reason' => $d->reason_code,
                    'photos' => count($d->photos ?? []),
                    'status' => $d->status === 'rejected' ? 'declined' : $d->status,
                    'refunded' => $d->status === 'approved' ? round((float) $d->resolution_amount, 2) : 0,
                    'driver_charged' => $d->driver_charged ? 'yes' : 'no',
                    'resolved_at' => $d->resolved_at?->toDateTimeString() ?? '',
                    'admin_note' => $d->admin_note ?? '',
                ];
            }
        }

        return [
            'columns' => $this->columns([
                'order_no' => 'Order', 'reported_at' => 'Reported', 'customer' => 'Customer', 'driver' => 'Driver', 'reason' => 'Reason', 'photos' => 'Photos',
                'status' => 'Status', 'refunded' => 'Refunded', 'driver_charged' => 'Charged to driver', 'resolved_at' => 'Decided', 'admin_note' => 'Note to customer',
            ]),
            'summary' => $this->round($s),
            'rows' => $rows,
            'total' => $total,
        ];
    }

    // ---- helpers ---------------------------------------------------------------------------

    /** Jobs placed in the range, narrowed by the filters. @return Builder<CourierOrder> */
    private function scoped(array $f): Builder
    {
        return CourierOrder::query()
            ->whereDate('created_at', '>=', $f['date_from'])
            ->whereDate('created_at', '<=', $f['date_to'])
            ->when($f['zone_id'], fn ($q, $v) => $q->where('zone_id', $v))
            ->when($f['status'], fn ($q, $v) => $q->where('status', $v))
            ->when($f['payment_method'], fn ($q, $v) => $q->where('payment_method', $v))
            ->when($f['channel'], fn ($q, $v) => $q->where('channel', $v));
    }

    /** A tip counts once it is held or paid to the driver (a refunded tip is not income). */
    private function tip(CourierOrder $o): float
    {
        return in_array($o->tip_status, ['held', 'paid'], true) ? (float) $o->tip_amount : 0.0;
    }

    /** @return array<string, string> zone id => name */
    private function zoneNames(): array
    {
        try {
            return Zone::query()->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** @param  array<string, string>  $labels @return list<array{key: string, label: string}> */
    private function columns(array $labels): array
    {
        return array_map(fn ($k, $l) => ['key' => $k, 'label' => $l], array_keys($labels), array_values($labels));
    }

    /** @param  array<string, mixed>  $values @return array<string, mixed> money to 2 places, other numbers untouched */
    private function round(array $values): array
    {
        return array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $values);
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return $value ? Carbon::parse((string) $value)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
