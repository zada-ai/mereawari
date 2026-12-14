<?php

namespace Tests\Feature\Courier;

use App\Models\Payment\DriverWallet;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

class CourierCalloutCapTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('courier_callout_fee_enabled', '1');
        $this->setting('courier_callout_fee_percent', '50');
        $this->setting('courier_callout_max_per_day', '2');
    }

    /** One claimed job, driver arrived (verified), then the customer cancels. Returns the fee paid. */
    private function cancelledAfterArrival($driver, string $by = 'customer'): CourierOrder
    {
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob(['payment_method' => 'cash'])->id);
        $this->arriveAt($driver, $order->stops()->orderBy('sequence')->first());

        app(CourierOrderService::class)->cancel($order, null, $by);

        return CourierOrder::find($order->id); // the fee is settled just after the cancellation commits
    }

    private function failedAfterArrival($driver): CourierOrder
    {
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob(['payment_method' => 'cash'])->id);
        $stop = $order->stops()->orderBy('sequence')->first();
        $this->arriveAt($driver, $stop);
        app(CourierStopService::class)->fail($driver, $stop->id, 'sender_unavailable');

        return CourierOrder::find($order->id);
    }

    private function earned($driver): float
    {
        return (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
    }

    public function test_fees_stop_once_the_driver_has_hit_the_daily_cap(): void
    {
        $driver = $this->makeDriver();

        $a = $this->cancelledAfterArrival($driver);
        $b = $this->cancelledAfterArrival($driver);
        $c = $this->cancelledAfterArrival($driver);

        $this->assertGreaterThan(0, (float) $a->callout_fee);
        $this->assertGreaterThan(0, (float) $b->callout_fee);
        $this->assertEquals(0, (float) $c->callout_fee, 'third in 24 h is over the cap');
        $this->assertEqualsWithDelta((float) $a->callout_fee + (float) $b->callout_fee, $this->earned($driver), 0.001);
        $this->assertSame('cancelled', $c->status, 'the cancellation itself still happens');
        $this->assertNotNull(CourierOrder::find($c->id)->settled_at, 'decided, so the sweep does not retry it');
    }

    public function test_failed_jobs_and_cancellations_share_the_same_allowance(): void
    {
        $driver = $this->makeDriver();
        $this->failedAfterArrival($driver);
        $this->cancelledAfterArrival($driver);

        $third = $this->failedAfterArrival($driver);

        $this->assertEquals(0, (float) $third->callout_fee);
    }

    public function test_another_driver_is_not_affected(): void
    {
        $busy = $this->makeDriver();
        $this->cancelledAfterArrival($busy);
        $this->cancelledAfterArrival($busy);

        $other = $this->cancelledAfterArrival($this->makeDriver());

        $this->assertGreaterThan(0, (float) $other->callout_fee);
    }

    public function test_fees_paid_more_than_a_day_ago_no_longer_count(): void
    {
        $driver = $this->makeDriver();
        $old1 = $this->cancelledAfterArrival($driver);
        $old2 = $this->cancelledAfterArrival($driver);
        CourierOrder::whereIn('id', [$old1->id, $old2->id])->update(['settled_at' => now()->subHours(25)]);

        $fresh = $this->cancelledAfterArrival($driver);

        $this->assertGreaterThan(0, (float) $fresh->callout_fee);
    }

    public function test_jobs_that_paid_nothing_do_not_use_up_the_allowance(): void
    {
        $driver = $this->makeDriver();
        foreach (range(1, 3) as $i) { // arrived from across town: settled, but no fee was ever paid
            $order = app(CourierPoolService::class)->claim($driver, $this->createJob(['payment_method' => 'cash'])->id);
            app(CourierStopService::class)->arrive($driver, $order->stops()->orderBy('sequence')->first()->id, 1.0, 1.0, 5.0);
            app(CourierOrderService::class)->cancel($order, null, 'customer');
            $this->assertEquals(0, (float) CourierOrder::find($order->id)->callout_fee);
        }

        $paid = $this->cancelledAfterArrival($driver);

        $this->assertGreaterThan(0, (float) $paid->callout_fee, 'only fees actually paid count towards the cap');
    }

    public function test_zero_means_no_cap(): void
    {
        $this->setting('courier_callout_max_per_day', '0');
        $driver = $this->makeDriver();

        foreach (range(1, 5) as $i) {
            $this->assertGreaterThan(0, (float) $this->cancelledAfterArrival($driver)->callout_fee);
        }
    }

    public function test_the_setting_is_validated(): void
    {
        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';

        $this->postJson('/courier/admin/settings', ['settings' => ['courier_callout_max_per_day' => -1]])->assertStatus(422);
        $this->postJson('/courier/admin/settings', ['settings' => ['courier_callout_max_per_day' => 5]])->assertOk();
    }
}
