<?php

namespace Tests\Feature\Courier;

use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierPoolService;

class CourierWideningTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('courier_pool_radius_km', '5');
        $this->setting('courier_pool_max_radius_km', '12');
        $this->setting('courier_pool_radius_step_km', '5');
        $this->setting('courier_pool_widen_after_minutes', '5');
        $this->setting('courier_pool_expiry_minutes', '30');
    }

    private function age(CourierOrder $o, int $minutes): void
    {
        // Query-level update: a stale model would skip the write when the value looks unchanged.
        CourierOrder::query()->whereKey($o->id)->update(['pool_widen_at' => now()->subMinutes($minutes)]);
    }

    /** A driver about 8 km from the pickup (12.9, 77.6): outside the first radius, inside the second. */
    private function farDriverPoolCount(): int
    {
        return app(CourierPoolService::class)->poolFor($this->makeDriver(), 12.9 + 0.072, 77.6)->count();
    }

    public function test_a_new_job_starts_close_and_schedules_its_first_widening(): void
    {
        $order = $this->createJob();

        $this->assertEquals(5, (float) $order->pool_radius_km);
        $this->assertNotNull($order->pool_widen_at);
        $this->assertTrue($order->pool_widen_at->isFuture());
        $this->assertSame(0, $this->farDriverPoolCount(), 'a far driver cannot see it yet');
    }

    public function test_an_unclaimed_job_reaches_further_out_when_its_time_comes(): void
    {
        $order = $this->createJob();
        $pool = app(CourierPoolService::class);

        $this->assertSame(0, $pool->widenStale(), 'not due yet');

        $this->age($order, 1);
        $this->assertSame(1, $pool->widenStale());

        $fresh = $order->fresh();
        $this->assertEquals(10, (float) $fresh->pool_radius_km);
        $this->assertTrue($fresh->pool_widen_at->isFuture(), 'another step is still possible, so it is scheduled');
        $this->assertSame(1, $this->farDriverPoolCount(), 'the far driver now sees it');
    }

    public function test_widening_stops_at_the_maximum_radius(): void
    {
        $order = $this->createJob();
        $pool = app(CourierPoolService::class);

        $this->age($order, 1);
        $pool->widenStale(); // 5 -> 10
        $this->age($order, 1);
        $pool->widenStale(); // 10 -> 12 (capped, not 15)

        $fresh = $order->fresh();
        $this->assertEquals(12, (float) $fresh->pool_radius_km);
        $this->assertNull($fresh->pool_widen_at, 'nothing further to widen to');
        $this->assertSame(0, $pool->widenStale());
    }

    public function test_a_claimed_job_is_never_widened(): void
    {
        $order = $this->createJob();
        app(CourierPoolService::class)->claim($this->makeDriver(), $order->id);
        $this->age($order, 10);

        $this->assertSame(0, app(CourierPoolService::class)->widenStale());
        $this->assertEquals(5, (float) $order->fresh()->pool_radius_km);
    }

    public function test_widening_can_be_switched_off(): void
    {
        $this->setting('courier_pool_radius_step_km', '0');
        $order = $this->createJob();

        $this->assertNull($order->pool_widen_at, 'no widening is ever scheduled');
        $this->age($order, 10);
        $this->assertSame(0, app(CourierPoolService::class)->widenStale());
        $this->assertEquals(5, (float) $order->fresh()->pool_radius_km);
    }

    public function test_a_job_already_at_the_maximum_has_nothing_scheduled(): void
    {
        $this->setting('courier_pool_radius_km', '12');

        $this->assertNull($this->createJob()->pool_widen_at);
    }

    public function test_a_job_past_its_final_deadline_expires_instead_of_widening(): void
    {
        $order = $this->createJob();
        $order->update(['pool_widen_at' => now()->subMinute(), 'pool_expires_at' => now()->subSecond()]);
        $pool = app(CourierPoolService::class);

        $this->assertSame(0, $pool->widenStale());
        $this->assertSame(1, $pool->expireStale());
        $this->assertSame('expired', $order->fresh()->status);
    }

    public function test_a_released_job_starts_a_fresh_widening_cycle(): void
    {
        $driver = $this->makeDriver();
        $pool = app(CourierPoolService::class);
        $order = $this->createJob();
        $this->age($order, 1);
        $pool->widenStale(); // now 10 km

        $claimed = $pool->claim($driver, $order->id);
        $pool->release($driver, $claimed->id);

        $fresh = $order->fresh();
        $this->assertEquals(5, (float) $fresh->pool_radius_km, 'back to the starting radius');
        $this->assertTrue($fresh->pool_widen_at->isFuture());
    }

    public function test_the_scheduled_command_widens_then_expires(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $widen = $this->createJob();
        $this->age($widen, 1);
        $expire = $this->createJob();
        $expire->update(['pool_expires_at' => now()->subMinute(), 'pool_widen_at' => null]);

        $this->artisan('courier:expire-pool')->expectsOutputToContain('widened 1, expired 1')->assertSuccessful();

        $this->assertEquals(10, (float) $widen->fresh()->pool_radius_km);
        $this->assertSame('expired', $expire->fresh()->status);
    }
}
