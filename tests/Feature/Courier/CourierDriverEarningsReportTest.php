<?php

namespace Tests\Feature\Courier;

use Carbon\Carbon;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierDriverEarningsReport;

class CourierDriverEarningsReportTest extends CourierTestCase
{
    private $driver;

    private $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->driver = $this->makeDriver();
        $this->other = $this->makeDriver();
    }

    private function report(): CourierDriverEarningsReport
    {
        return app(CourierDriverEarningsReport::class);
    }

    /** A job in the given end state, settled at $when, claimed by $driver. */
    private function job(array $attrs = [], $driver = null, $when = null): CourierOrder
    {
        $order = $this->createJob(['payment_method' => 'cash']); // the real payment method is set below
        CourierOrder::query()->whereKey($order->id)->update($attrs + [
            'payment_method' => 'wallet',
            'status' => 'completed',
            'claimed_by_driver_id' => ($driver ?? $this->driver)->id,
            'settled_at' => $when ?? now(),
            'driver_amount' => 100,
            'tip_amount' => 0,
            'tip_status' => null,
            'callout_fee' => 0,
        ]);

        return CourierOrder::find($order->id);
    }

    private function today(): array
    {
        return [now()->startOfDay(), now()->endOfDay()];
    }

    public function test_a_driver_with_no_jobs_earns_nothing(): void
    {
        [$from, $to] = $this->today();
        $this->assertSame(
            ['amount' => 0.0, 'jobs' => 0, 'cash' => 0.0, 'wallet' => 0.0],
            $this->report()->period($this->driver->id, $from, $to)
        );
    }

    public function test_a_completed_wallet_job_counts_its_delivery_share_as_wallet(): void
    {
        $this->job(['driver_amount' => 120.5]);
        [$from, $to] = $this->today();

        $r = $this->report()->period($this->driver->id, $from, $to);

        $this->assertSame(120.5, $r['amount']);
        $this->assertSame(1, $r['jobs']);
        $this->assertSame(120.5, $r['wallet']);
        $this->assertSame(0.0, $r['cash']);
    }

    public function test_a_cash_job_is_counted_as_cash_in_hand(): void
    {
        $this->job(['payment_method' => 'cash', 'driver_amount' => 80]);
        $this->job(['driver_amount' => 20]);
        [$from, $to] = $this->today();

        $r = $this->report()->period($this->driver->id, $from, $to);

        $this->assertSame(100.0, $r['amount']);
        $this->assertSame(80.0, $r['cash']);
        $this->assertSame(20.0, $r['wallet']);
    }

    public function test_only_a_paid_tip_is_added(): void
    {
        $this->job(['driver_amount' => 100, 'tip_amount' => 15, 'tip_status' => 'paid']);
        $this->job(['driver_amount' => 100, 'tip_amount' => 40, 'tip_status' => 'held']);
        [$from, $to] = $this->today();

        $this->assertSame(215.0, $this->report()->period($this->driver->id, $from, $to)['amount']);
    }

    public function test_a_failed_job_counts_only_its_callout_fee_and_nothing_when_there_is_none(): void
    {
        $this->job(['status' => 'failed', 'driver_amount' => 100, 'callout_fee' => 50]);
        $this->job(['status' => 'failed', 'driver_amount' => 100, 'callout_fee' => 0]);
        $this->job(['status' => 'cancelled', 'driver_amount' => 100, 'callout_fee' => 25]);
        [$from, $to] = $this->today();

        $r = $this->report()->period($this->driver->id, $from, $to);

        $this->assertSame(75.0, $r['amount']);
        $this->assertSame(2, $r['jobs']); // the failed job with no fee earned nothing
    }

    public function test_other_drivers_jobs_and_unsettled_or_unfinished_jobs_are_left_out(): void
    {
        $this->job(['driver_amount' => 100], $this->other);
        $this->job(['driver_amount' => 100, 'settled_at' => null]);
        $this->job(['driver_amount' => 100, 'status' => 'in_progress']);
        [$from, $to] = $this->today();

        $this->assertSame(0.0, $this->report()->period($this->driver->id, $from, $to)['amount']);
        $this->assertSame(100.0, $this->report()->period($this->other->id, $from, $to)['amount']);
    }

    public function test_a_job_counts_on_the_day_it_was_settled_only(): void
    {
        $this->job(['driver_amount' => 60], null, now()->subDay());
        $this->job(['driver_amount' => 40]);

        $this->assertSame(40.0, $this->report()->onDay($this->driver->id, now()->toDateString()));
        $this->assertSame(60.0, $this->report()->onDay($this->driver->id, now()->subDay()->toDateString()));
    }

    public function test_per_day_gives_seven_days_that_add_up_to_the_week(): void
    {
        $monday = Carbon::now()->startOfWeek();
        $this->job(['driver_amount' => 10], null, $monday->copy()->addHours(9));
        $this->job(['driver_amount' => 30], null, $monday->copy()->addDays(2)->addHours(9));

        $days = $this->report()->perDay($this->driver->id, $monday);

        $this->assertCount(7, $days);
        $this->assertSame(10.0, $days[$monday->format('Y-m-d')]);
        $this->assertSame(30.0, $days[$monday->copy()->addDays(2)->format('Y-m-d')]);
        $this->assertSame(40.0, array_sum($days));
        $this->assertSame(40.0, $this->report()->period($this->driver->id, $monday->copy()->startOfDay(), $monday->copy()->endOfWeek())['amount']);
    }

    public function test_jobs_on_a_day_list_each_job_with_its_kind_and_amount(): void
    {
        $done = $this->job(['driver_amount' => 100, 'tip_amount' => 10, 'tip_status' => 'paid'], null, now()->subHour());
        $failed = $this->job(['status' => 'failed', 'callout_fee' => 50]);

        $jobs = $this->report()->jobsOn($this->driver->id, now()->toDateString());

        $this->assertCount(2, $jobs);
        $this->assertSame($failed->id, $jobs[0]['id']); // newest first
        $this->assertSame('callout', $jobs[0]['kind']);
        $this->assertSame(50.0, $jobs[0]['amount']);
        $this->assertSame('delivery', $jobs[1]['kind']);
        $this->assertSame(110.0, $jobs[1]['amount']);
        $this->assertSame($done->order_no, $jobs[1]['order_no']);
    }
}
