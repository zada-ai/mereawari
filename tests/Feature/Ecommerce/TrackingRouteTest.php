<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Services\Maps\DTO\RouteResult;
use App\Services\Maps\Providers\GoogleMapProvider;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Modules\Courier\Services\CourierPoolService;

/**
 * Q6-T4: the road path for the current leg of a package, from the configured map provider. Costs are capped (one lookup per
 * package and leg per minute) and a provider failure never breaks tracking.
 */
class TrackingRouteTest extends EcommerceReturnTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The map provider reads its settings (map type, keys) from here.
        \Illuminate\Support\Facades\Schema::create('third_party_settings', function ($t) {
            $t->increments('id');
            $t->string('module')->nullable();
            $t->string('name')->nullable();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Cache::flush();
    }

    private function track($sub, string $query = ''): array
    {
        Sanctum::actingAs($this->user);

        return $this->getJson("/api/v1/ecommerce/orders/{$sub->ecommerce_order_id}/sub-orders/{$sub->id}/tracking{$query}")->assertOk()->json('data');
    }

    private function provider(?RouteResult $result, int $times, bool $throws = false)
    {
        $mock = Mockery::mock(GoogleMapProvider::class);
        $expectation = $mock->shouldReceive('directions')->times($times);
        $throws ? $expectation->andThrow(new \RuntimeException('boom')) : $expectation->andReturn($result);
        $this->app->instance(GoogleMapProvider::class, $mock);

        return $mock;
    }

    private function road(): RouteResult
    {
        return new RouteResult(distanceMeters: 1800.0, durationSeconds: 420, encodedPolyline: '_p~iF~ps|U_ulLnnqC');
    }

    private function assigned()
    {
        $sub = $this->packed('cod', 1);
        app(CourierPoolService::class)->claim($this->makeDriver(), $this->courierJob($sub)->id);

        return $sub;
    }

    public function test_heading_to_the_seller_the_route_starts_where_the_app_saw_the_courier(): void
    {
        $sub = $this->assigned();
        $mock = Mockery::mock(GoogleMapProvider::class);
        $mock->shouldReceive('directions')->withArgs(fn ($a, $b, $c, $d) => $a === 12.95 && $b === 77.55 && $c === 12.90 && $d === 77.60)->once()->andReturn($this->road());
        $this->app->instance(GoogleMapProvider::class, $mock);

        $t = $this->track($sub, '?from_lat=12.95&from_lng=77.55');

        $this->assertSame('to_seller', $t['route']['leg']);
        $this->assertSame('_p~iF~ps|U_ulLnnqC', $t['route']['polyline']);
        $this->assertEquals(1800, $t['route']['distance_m']);
        $this->assertSame(420, $t['route']['duration_s']);
    }

    public function test_heading_to_the_seller_without_a_courier_position_there_is_no_route_and_no_lookup(): void
    {
        $sub = $this->assigned();
        $this->provider($this->road(), 0);

        $this->assertNull($this->track($sub)['route']);
    }

    public function test_on_the_way_to_the_customer_the_route_goes_to_the_address_and_falls_back_to_the_seller_as_start(): void
    {
        $sub = $this->packed('cod', 1);
        $this->claimAndPickUp($sub, $this->makeDriver());
        $mock = Mockery::mock(GoogleMapProvider::class);
        $mock->shouldReceive('directions')->withArgs(fn ($a, $b, $c, $d) => $a === 12.90 && $b === 77.60 && $c === 12.97 && $d === 77.59)->once()->andReturn($this->road());
        $this->app->instance(GoogleMapProvider::class, $mock);

        $t = $this->track($sub);

        $this->assertSame('to_customer', $t['route']['leg']);
    }

    public function test_polling_inside_a_minute_costs_one_lookup(): void
    {
        $sub = $this->assigned();
        $this->provider($this->road(), 1);

        $this->track($sub, '?from_lat=12.95&from_lng=77.55');
        $second = $this->track($sub, '?from_lat=12.96&from_lng=77.56');
        $this->track($sub, '?from_lat=12.97&from_lng=77.57');

        $this->assertNotNull($second['route'], 'everyone inside the minute gets the same path');
    }

    public function test_after_the_minute_it_is_looked_up_again(): void
    {
        $sub = $this->assigned();
        $this->provider($this->road(), 2);

        $this->track($sub, '?from_lat=12.95&from_lng=77.55');
        Cache::flush();
        $this->track($sub, '?from_lat=12.95&from_lng=77.55');
    }

    public function test_each_leg_has_its_own_cache(): void
    {
        $sub = $this->assigned();
        $this->provider($this->road(), 2);
        $this->track($sub, '?from_lat=12.95&from_lng=77.55');

        \Illuminate\Support\Facades\DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['status' => 'out_for_delivery']);
        $t = $this->track($sub);

        $this->assertSame('to_customer', $t['state']);
        $this->assertSame('to_customer', $t['route']['leg'], 'the earlier leg\'s cached path is not reused for the next leg');
    }

    public function test_a_provider_that_fails_or_finds_nothing_gives_no_route_and_is_not_hammered(): void
    {
        $sub = $this->assigned();
        $this->provider(null, 1, throws: true);

        $first = $this->track($sub, '?from_lat=12.95&from_lng=77.55');
        $second = $this->track($sub, '?from_lat=12.95&from_lng=77.55');

        $this->assertSame('to_seller', $first['state'], 'tracking itself still works');
        $this->assertNull($first['route']);
        $this->assertNull($second['route']);
    }

    public function test_a_result_without_a_path_is_no_route(): void
    {
        $sub = $this->assigned();
        $this->provider(new RouteResult(distanceMeters: 10.0, durationSeconds: 5, encodedPolyline: null), 1);

        $this->assertNull($this->track($sub, '?from_lat=12.95&from_lng=77.55')['route']);
    }

    public function test_the_setting_turns_it_off_without_any_lookup(): void
    {
        $sub = $this->assigned();
        Setting::query()->updateOrCreate(['name' => 'ecommerce_tracking_route_enabled'], ['value' => '0']);
        Setting::clearSettingsCache();
        $this->provider($this->road(), 0);

        $this->assertNull($this->track($sub, '?from_lat=12.95&from_lng=77.55')['route']);
    }

    public function test_before_pickup_and_after_delivery_there_is_no_route(): void
    {
        $this->provider($this->road(), 0);

        $this->assertNull($this->track($this->place('cod', 1)->subOrders[0], '?from_lat=12.95&from_lng=77.55')['route']);
        $this->assertNull($this->track($this->packed('cod', 1), '?from_lat=12.95&from_lng=77.55')['route']);
        $this->assertNull($this->track($this->delivered(), '?from_lat=12.95&from_lng=77.55')['route']);
    }

    public function test_a_nonsense_position_is_refused(): void
    {
        $sub = $this->assigned();
        Sanctum::actingAs($this->user);

        $this->getJson("/api/v1/ecommerce/orders/{$sub->ecommerce_order_id}/sub-orders/{$sub->id}/tracking?from_lat=999&from_lng=1")->assertStatus(422);
    }
}
