<?php

namespace Modules\Courier\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Driver-Earnings-Report
 *
 * What a driver earned from courier jobs (and marketplace deliveries, which are courier jobs), so
 * the driver's Earnings screens can show it next to their ride earnings. Read-only: it never
 * moves money (that is `CourierEarningsService`).
 *
 * A job counts on the day it was settled (the day the money was credited or posted):
 *  - completed: the driver's delivery share + the tip, once the tip has been paid out;
 *  - failed / cancelled: the call-out fee, if one was paid.
 * Cash vs wallet follows how the customer paid the fare: a cash job's share is cash in the driver's
 * hands (they owe the platform its commission), everything else reaches the wallet.
 */
class CourierDriverEarningsReport
{
    /** SQL for one job's earning, shared by every figure so they always add up. */
    private const EARNING_SQL = "CASE WHEN status = 'completed'
        THEN COALESCE(driver_amount, 0) + CASE WHEN tip_status = 'paid' THEN COALESCE(tip_amount, 0) ELSE 0 END
        ELSE COALESCE(callout_fee, 0) END";

    /**
     * @return array{amount: float, jobs: int, cash: float, wallet: float}
     */
    public function period(int $driverId, Carbon $from, Carbon $to): array
    {
        $empty = ['amount' => 0.0, 'jobs' => 0, 'cash' => 0.0, 'wallet' => 0.0];

        if (! $this->available()) {
            return $empty;
        }

        try {
            $row = $this->base($driverId, $from, $to)
                ->selectRaw('COUNT(*) as jobs')
                ->selectRaw('COALESCE(SUM('.self::EARNING_SQL.'), 0) as amount')
                ->selectRaw("COALESCE(SUM(CASE WHEN payment_method = 'cash' THEN ".self::EARNING_SQL.' ELSE 0 END), 0) as cash')
                ->first();
        } catch (\Throwable $e) {
            Log::warning('Courier earnings report failed', ['driver_id' => $driverId, 'error' => $e->getMessage()]);

            return $empty;
        }

        $amount = round((float) $row->amount, 2);
        $cash = round((float) $row->cash, 2);

        return [
            'amount' => $amount,
            'jobs' => (int) $row->jobs,
            'cash' => $cash,
            'wallet' => round($amount - $cash, 2),
        ];
    }

    /** One day's total, `Y-m-d` or any Carbon-parsable date. */
    public function onDay(int $driverId, $date): float
    {
        $day = Carbon::parse($date);

        return $this->period($driverId, $day->copy()->startOfDay(), $day->copy()->endOfDay())['amount'];
    }

    /**
     * Seven daily totals starting at $weekStart, keyed by `Y-m-d`.
     *
     * @return array<string, float>
     */
    public function perDay(int $driverId, Carbon $weekStart): array
    {
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $weekStart->copy()->startOfDay()->addDays($i);
            $days[$day->format('Y-m-d')] = $this->onDay($driverId, $day);
        }

        return $days;
    }

    /**
     * The jobs behind a day's figure, newest first.
     *
     * @return array<int, array{id: string, order_no: string, kind: string, time: string, amount: float, payment: string}>
     */
    public function jobsOn(int $driverId, $date): array
    {
        if (! $this->available()) {
            return [];
        }

        $day = Carbon::parse($date);

        try {
            return $this->base($driverId, $day->copy()->startOfDay(), $day->copy()->endOfDay())
                ->selectRaw('id, order_no, status, payment_method, settled_at')
                ->selectRaw(self::EARNING_SQL.' as earning')
                ->orderByDesc('settled_at')
                ->get()
                ->map(fn ($o) => [
                    'id' => (string) $o->id,
                    'order_no' => (string) $o->order_no,
                    'kind' => $o->status === CourierOrderStatus::Completed->value ? 'delivery' : 'callout',
                    'time' => Carbon::parse($o->settled_at)->toDateTimeString(),
                    'amount' => round((float) $o->earning, 2),
                    'payment' => $o->payment_method === 'cash' ? 'cash' : 'wallet',
                ])
                ->values()
                ->all();
        } catch (\Throwable $e) {
            Log::warning('Courier earnings jobs failed', ['driver_id' => $driverId, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /** Settled jobs of one driver in a window that actually earned something. */
    private function base(int $driverId, Carbon $from, Carbon $to)
    {
        return CourierOrder::query()
            ->where('claimed_by_driver_id', $driverId)
            ->whereIn('status', [
                CourierOrderStatus::Completed->value,
                CourierOrderStatus::Failed->value,
                CourierOrderStatus::Cancelled->value,
            ])
            ->whereNotNull('settled_at')
            ->whereBetween('settled_at', [$from, $to])
            ->whereRaw('('.self::EARNING_SQL.') > 0');
    }

    /** The courier tables may be missing on an install that never ran the module's migrations. */
    private function available(): bool
    {
        try {
            return Schema::hasTable('courier_orders');
        } catch (\Throwable) {
            return false;
        }
    }
}
