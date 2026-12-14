<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Services\CourierPoolService;

/**
 * Q6 server side: what the "track this package" screen is told, and when. The courier is named only while one is on the
 * package, never with a phone number or surname; the live position is not here (the driver app publishes it).
 */
class TrackingTest extends EcommerceReturnTestCase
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
    }

    private function track($sub): array
    {
        Sanctum::actingAs($this->user);

        return $this->getJson("/api/v1/ecommerce/orders/{$sub->ecommerce_order_id}/sub-orders/{$sub->id}/tracking")->assertOk()->json('data');
    }

    public function test_before_a_courier_there_is_a_map_of_two_pins_and_no_courier(): void
    {
        $placed = $this->place('cod', 1)->subOrders[0];
        $t = $this->track($placed);
        $this->assertSame('preparing', $t['state']);
        $this->assertFalse($t['trackable']);
        $this->assertNull($t['courier']);
        $this->assertSame(12.90, $t['seller']['lat']);
        $this->assertSame(77.60, $t['seller']['lng']);
        $this->assertSame('One', $t['seller']['name']);
        $this->assertSame(12.97, $t['destination']['lat']);
        $this->assertSame('12 MG Road', $t['destination']['address']);
        $this->assertNotNull($t['estimated_delivery_at']);
        $this->assertSame(45, $t['poll_seconds']);

        $packed = $this->packed('cod', 1);
        $t = $this->track($packed);
        $this->assertSame('finding_courier', $t['state'], 'packed and waiting for a courier');
        $this->assertNull($t['courier']);
    }

    public function test_once_a_courier_takes_it_they_are_named_by_first_name_only_and_the_node_to_watch_is_given(): void
    {
        $sub = $this->packed('cod', 1);
        $driver = $this->makeDriver(['name' => 'Ravi Kumar']);
        app(CourierPoolService::class)->claim($driver, $this->courierJob($sub)->id);

        $t = $this->track($sub);

        $this->assertSame('to_seller', $t['state']);
        $this->assertTrue($t['trackable']);
        $this->assertSame($driver->id, $t['courier']['id']);
        $this->assertSame('Ravi', $t['courier']['first_name'], 'a first name is enough to recognise who is coming');
        $this->assertNotEmpty($t['courier']['vehicle_icon']);
        $this->assertSame(['id', 'first_name', 'vehicle_icon'], array_keys($t['courier']), 'no phone number, surname or anything else');
        $this->assertNull($t['delivery_code'], 'the code is only for the door, not while the courier is on the way to the seller');
        $this->assertSame(20, $t['poll_seconds']);
        $this->assertStringNotContainsString('mobile', json_encode($t));
        $this->assertStringNotContainsString('phone', json_encode($t));
    }

    public function test_on_the_way_to_the_customer_the_delivery_code_shows_only_while_the_code_is_on(): void
    {
        $sub = $this->packed('cod', 1);
        $this->claimAndPickUp($sub, $this->makeDriver());

        $t = $this->track($sub);
        $this->assertSame('to_customer', $t['state']);
        $this->assertSame($sub->fresh()->delivery_code, $t['delivery_code']);

        Setting::query()->updateOrCreate(['name' => 'ecommerce_delivery_code_enabled'], ['value' => '0']);
        Setting::clearSettingsCache();
        $this->assertNull($this->track($sub)['delivery_code']);
    }

    public function test_after_delivery_or_cancellation_there_is_no_courier_and_no_code(): void
    {
        $delivered = $this->delivered();
        $t = $this->track($delivered);
        $this->assertSame('delivered', $t['state']);
        $this->assertNull($t['courier']);
        $this->assertNull($t['delivery_code']);
        $this->assertNull($t['estimated_delivery_at']);

        $cancelled = $this->place('wallet', 1)->subOrders[0];
        app(\Modules\Ecommerce\Services\EcommerceOrderService::class)->cancelByCustomer($cancelled->id, $this->user);
        $t = $this->track($cancelled);
        $this->assertSame('not_trackable', $t['state']);
        $this->assertFalse($t['trackable']);
        $this->assertNull($t['courier']);
    }

    public function test_a_courier_who_left_the_job_is_not_shown(): void
    {
        $sub = $this->packed('cod', 1);
        $driver = $this->makeDriver();
        app(CourierPoolService::class)->claim($driver, $this->courierJob($sub)->id);
        $this->assertNotNull($this->track($sub)['courier']);

        DB::table('courier_orders')->where('id', $sub->fresh()->courier_order_id)->update(['claimed_by_driver_id' => null]);
        $this->assertNull($this->track($sub)['courier'], 'no assignment, nobody to show (the share is still marked assigned until the next sync)');
    }

    public function test_the_estimate_settings_the_app_uses_to_say_how_far_away_are_the_same_as_the_estimates(): void
    {
        $sub = $this->place('cod', 1)->subOrders[0];
        $this->assertEquals(['minutes_per_km' => 4.0, 'road_factor' => 1.3], $this->track($sub)['eta']);

        Setting::query()->updateOrCreate(['name' => 'ecommerce_eta_minutes_per_km'], ['value' => '6']);
        Setting::query()->updateOrCreate(['name' => 'ecommerce_estimate_road_factor'], ['value' => '1.5']);
        Setting::clearSettingsCache();
        $this->assertEquals(['minutes_per_km' => 6.0, 'road_factor' => 1.5], $this->track($sub)['eta']);
    }

    public function test_only_the_owner_can_track_and_a_foreign_package_is_not_found(): void
    {
        $sub = $this->packed('cod', 1);
        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        Sanctum::actingAs($other);

        $this->getJson("/api/v1/ecommerce/orders/{$sub->ecommerce_order_id}/sub-orders/{$sub->id}/tracking")->assertNotFound();
        $mine = $this->place('cod', 1)->subOrders[0];
        Sanctum::actingAs($this->user);
        $this->getJson("/api/v1/ecommerce/orders/{$mine->ecommerce_order_id}/sub-orders/{$sub->id}/tracking")->assertNotFound('a package of another order is not found through this order');
        $this->getJson("/api/v1/ecommerce/orders/{$mine->ecommerce_order_id}/sub-orders/99999/tracking")->assertNotFound();
    }
}
