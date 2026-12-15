<?php

namespace Tests\Feature\Courier;

use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierClaimHistory;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierQuoteService;

class CourierPoolTest extends CourierTestCase
{
    public function test_created_job_is_priced_pooled_and_has_stops_parcels_and_otp(): void
    {
        $this->seedPricing();
        $order = $this->createJob();

        $this->assertSame('pooled', $order->status);
        $this->assertCount(2, $order->stops);
        $this->assertCount(1, $order->parcels);
        $this->assertNull($order->stops[0]->otp);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $order->stops[1]->otp);
        $this->assertSame(['photo' => true, 'otp' => false, 'signature' => false], $order->pod_requirements);
        $this->assertEqualsWithDelta(12.9, (float) $order->pickup_lat, 0.0001);
        // ~5.56 km straight line: 50 base + (5.56-2)*10 = ~85.6, small tier
        $this->assertGreaterThan(80, (float) $order->total_price);
        $this->assertEqualsWithDelta($order->total_price * 0.8, (float) $order->driver_amount, 0.02);
    }

    public function test_pricing_rule_precedence_zone_and_vehicle_beats_global(): void
    {
        $this->seedPricing();
        $zone = (string) \Illuminate\Support\Str::uuid();
        $veh = (string) \Illuminate\Support\Str::uuid();
        \DB::table('zones')->insert(['id' => $zone]);
        \DB::table('vehicle_types')->insert(['id' => $veh]);
        $specific = CourierPricingRule::query()->create(['zone_id' => $zone, 'vehicle_type_id' => $veh, 'service_level' => 'standard', 'base_fare' => 99, 'active' => true]);
        $zoneOnly = CourierPricingRule::query()->create(['zone_id' => $zone, 'service_level' => 'standard', 'base_fare' => 77, 'active' => true]);

        $q = app(CourierQuoteService::class);
        $this->assertSame($specific->id, $q->resolveRule($zone, $veh, 'standard')->id);
        $this->assertSame($zoneOnly->id, $q->resolveRule($zone, null, 'standard')->id);
        $this->assertNull($q->resolveRule(null, null, 'standard')->zone_id);
    }

    public function test_no_pricing_rule_is_a_domain_error(): void
    {
        $this->expectException(CourierException::class);
        $this->createJob();
    }

    public function test_parcel_must_be_picked_up_before_it_is_dropped(): void
    {
        $this->seedPricing();
        $payload = $this->jobPayload(['parcels' => [['pickup_index' => 1, 'dropoff_index' => 0]]]);

        $this->expectException(CourierException::class);
        app(\Modules\Courier\Services\CourierOrderService::class)->create($payload);
    }

    public function test_only_one_of_two_drivers_wins_the_claim(): void
    {
        $this->seedPricing();
        $order = $this->createJob();
        $a = $this->makeDriver();
        $b = $this->makeDriver();
        $pool = app(CourierPoolService::class);

        $won = $pool->claim($a, $order->id);
        $this->assertSame('assigned', $won->status);
        $this->assertSame($a->id, (int) $won->claimed_by_driver_id);

        try {
            $pool->claim($b, $order->id);
            $this->fail('Second claim should have been rejected');
        } catch (CourierException $e) {
            $this->assertSame('already_claimed', $e->errorCode);
            $this->assertSame(409, $e->httpStatus);
        }

        $this->assertSame($a->id, (int) CourierOrder::find($order->id)->claimed_by_driver_id);
        $this->assertSame(1, CourierClaimHistory::where('action', 'claimed')->count());
    }

    public function test_expired_job_cannot_be_claimed(): void
    {
        $this->seedPricing();
        $order = $this->createJob();
        $order->update(['pool_expires_at' => now()->subMinute()]);

        $this->expectExceptionObject(CourierException::alreadyClaimed());
        app(CourierPoolService::class)->claim($this->makeDriver(), $order->id);
    }

    public function test_job_cap_is_enforced(): void
    {
        $this->seedPricing();
        $this->setting('courier_max_active_jobs_per_driver', '2');
        $driver = $this->makeDriver();
        $pool = app(CourierPoolService::class);

        $pool->claim($driver, $this->createJob()->id);
        $pool->claim($driver, $this->createJob()->id);

        try {
            $pool->claim($driver, $this->createJob()->id);
            $this->fail('Cap should block the third claim');
        } catch (CourierException $e) {
            $this->assertSame('job_cap_reached', $e->errorCode);
        }
    }

    public function test_claim_is_blocked_only_while_a_taxi_passenger_is_on_board(): void
    {
        $this->seedPricing();
        $driver = $this->makeDriver();
        $pool = app(CourierPoolService::class);
        $job = $this->createJob();

        // Heading to a taxi pickup (trip not started) does not block.
        \DB::table('requests')->insert(['id' => 'r1', 'driver_id' => $driver->id, 'transport_type' => 'taxi', 'is_trip_start' => 0]);
        // A food delivery in progress is not a passenger either.
        \DB::table('requests')->insert(['id' => 'r2', 'driver_id' => $driver->id, 'transport_type' => 'food', 'is_trip_start' => 1]);
        $this->assertCount(1, $pool->poolFor($driver, 12.9, 77.6));

        \DB::table('requests')->where('id', 'r1')->update(['is_trip_start' => 1]);
        try {
            $pool->claim($driver, $job->id);
            $this->fail('Claim should be blocked with a passenger on board');
        } catch (CourierException $e) {
            $this->assertSame('taxi_trip_in_progress', $e->errorCode);
        }
        $this->assertSame('pooled', CourierOrder::find($job->id)->status);

        \DB::table('requests')->where('id', 'r1')->update(['is_completed' => 1]);
        $this->assertSame('assigned', $pool->claim($driver, $job->id)->status);
    }

    public function test_ineligible_drivers_see_nothing_and_cannot_claim(): void
    {
        $this->seedPricing();
        $order = $this->createJob();
        $optedOut = $this->makeDriver(['accepts_courier_delivery' => 0]);
        $pool = app(CourierPoolService::class);

        $this->assertCount(0, $pool->poolFor($optedOut, 12.9, 77.6));
        $this->expectExceptionObject(CourierException::notEligible());
        $pool->claim($optedOut, $order->id);
    }

    public function test_pool_is_filtered_by_radius_and_skip_and_sorted_nearest_first(): void
    {
        $this->seedPricing();
        $near = $this->createJob();
        $farPayload = $this->jobPayload();
        $farPayload['stops'][0]['latitude'] = 12.9300; // ~3.3 km from the driver
        $mid = app(\Modules\Courier\Services\CourierOrderService::class)->create($farPayload);
        $outPayload = $this->jobPayload();
        $outPayload['stops'][0]['latitude'] = 13.2000; // ~33 km: outside any radius
        app(\Modules\Courier\Services\CourierOrderService::class)->create($outPayload);

        $driver = $this->makeDriver();
        $pool = app(CourierPoolService::class);

        $list = $pool->poolFor($driver, 12.9, 77.6);
        $this->assertSame([$near->id, $mid->id], $list->pluck('id')->all());
        $this->assertEqualsWithDelta(0.0, $list[0]->pickup_distance_km, 0.01);
        $this->assertEqualsWithDelta(3.34, $list[1]->pickup_distance_km, 0.05);
        $this->assertEqualsWithDelta(5.56, \Modules\Courier\Support\CourierJobPresenter::card($list[0])['route_distance_km'], 0.01);

        $pool->skip($driver, $near->id);
        $this->assertSame([$mid->id], $pool->poolFor($driver, 12.9, 77.6)->pluck('id')->all());
    }

    public function test_vehicle_type_restricted_job_is_hidden_from_other_vehicles(): void
    {
        $this->seedPricing();
        $van = (string) \Illuminate\Support\Str::uuid();
        \DB::table('vehicle_types')->insert(['id' => $van]);
        $this->createJob(['vehicle_type_id' => $van]);

        $this->assertCount(0, app(CourierPoolService::class)->poolFor($this->makeDriver(['vehicle_type' => 'bike']), 12.9, 77.6));
        $this->assertCount(1, app(CourierPoolService::class)->poolFor($this->makeDriver(['vehicle_type' => $van]), 12.9, 77.6));
    }

    public function test_release_repools_and_records_penalty_only_outside_free_window(): void
    {
        $this->seedPricing();
        $this->setting('courier_release_penalty_amount', '25');
        $driver = $this->makeDriver();
        $pool = app(CourierPoolService::class);

        $fast = $pool->claim($driver, $this->createJob()->id);
        $pool->release($driver, $fast->id, 'changed mind');
        $this->assertSame('pooled', CourierOrder::find($fast->id)->status);
        $this->assertEquals(0, CourierClaimHistory::where('action', 'released')->first()->penalty_amount);

        $slow = $pool->claim($driver, $this->createJob()->id);
        $slow->update(['claimed_at' => now()->subMinutes(30)]);
        $pool->release($driver, $slow->id);
        $this->assertEquals(25, CourierClaimHistory::where('courier_order_id', $slow->id)->where('action', 'released')->first()->penalty_amount);
    }

    public function test_expire_stale_only_touches_unclaimed_overdue_jobs(): void
    {
        $this->seedPricing();
        $stale = $this->createJob();
        $stale->update(['pool_expires_at' => now()->subMinute()]);
        $fresh = $this->createJob();
        $claimed = app(CourierPoolService::class)->claim($this->makeDriver(), $this->createJob()->id);

        $this->assertSame(1, app(CourierPoolService::class)->expireStale());
        $this->assertSame('expired', CourierOrder::find($stale->id)->status);
        $this->assertSame('pooled', CourierOrder::find($fresh->id)->status);
        $this->assertSame('assigned', CourierOrder::find($claimed->id)->status);
    }

    public function test_future_scheduled_job_waits_then_publishes_when_due(): void
    {
        $this->seedPricing();
        $order = $this->createJob(['service_level' => 'scheduled', 'scheduled_at' => now()->addHours(5)->toIso8601String()]);
        $this->assertSame('placed', $order->status);

        $pool = app(CourierPoolService::class);
        $this->assertSame(0, $pool->publishDueScheduled());

        $order->update(['scheduled_at' => now()->addMinutes(30)]);
        $this->assertSame(1, $pool->publishDueScheduled());
        $this->assertSame('pooled', CourierOrder::find($order->id)->status);
    }
}
