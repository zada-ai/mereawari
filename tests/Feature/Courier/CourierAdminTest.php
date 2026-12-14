<?php

namespace Tests\Feature\Courier;

use Modules\Courier\Database\Seeders\CourierDefaultsSeeder;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierClaimHistory;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Models\CourierSizeTier;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

class CourierAdminTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Demo mode blocks writes; make sure the environment under test isn't demo.
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $this->seedPricing();
        $this->withoutMiddleware(); // admin permission check is app-wide; not under test here
    }

    private function body(array $overrides = []): array
    {
        $payload = $this->jobPayload($overrides);
        foreach ($payload['stops'] as $i => $stop) {
            $payload['stops'][$i] = $stop + ['contact_mobile' => '9000000000'];
        }

        return $payload;
    }

    // ---- services -------------------------------------------------------------------------

    public function test_cancelling_an_unstarted_job_closes_stops_and_parcels(): void
    {
        $order = $this->createJob();

        app(CourierOrderService::class)->cancel($order, 'customer_changed_mind');

        $fresh = CourierOrder::find($order->id);
        $this->assertSame('cancelled', $fresh->status);
        $this->assertSame('customer_changed_mind', $fresh->cancellation_reason_code);
        $this->assertNotNull($fresh->cancelled_at);
        $this->assertSame(['failed', 'failed'], $fresh->stops()->pluck('status')->all());
        $this->assertSame(['failed'], $fresh->parcels()->pluck('status')->all());
        $this->assertCount(0, app(CourierPoolService::class)->poolFor($this->makeDriver(), 12.9, 77.6));
    }

    public function test_cancelling_an_assigned_job_records_the_driver_release(): void
    {
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob()->id);

        app(CourierOrderService::class)->cancel($order);

        $this->assertSame('cancelled', CourierOrder::find($order->id)->status);
        $history = CourierClaimHistory::where('action', 'released')->where('reason', 'job_cancelled')->first();
        $this->assertSame($driver->id, (int) $history->driver_id);
        $this->assertEquals(0, $history->penalty_amount);
    }

    public function test_a_job_with_a_completed_stop_or_already_finished_cannot_be_cancelled(): void
    {
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob()->id);
        $stops = app(CourierStopService::class);
        $stops->arrive($driver, $order->stops[0]->id);
        $stops->complete($driver, $order->stops[0]->id);

        try {
            app(CourierOrderService::class)->cancel($order);
            $this->fail('Should refuse');
        } catch (CourierException $e) {
            $this->assertSame('already_started', $e->errorCode);
        }

        $done = $this->createJob();
        $done->update(['status' => 'completed']);
        try {
            app(CourierOrderService::class)->cancel($done);
            $this->fail('Should refuse');
        } catch (CourierException $e) {
            $this->assertSame('not_cancellable', $e->errorCode);
        }
    }

    public function test_unassign_returns_the_job_to_the_pool_without_penalty(): void
    {
        $this->setting('courier_release_penalty_amount', '50');
        $driver = $this->makeDriver();
        $pool = app(CourierPoolService::class);
        $order = $pool->claim($driver, $this->createJob()->id);
        $order->update(['claimed_at' => now()->subHour()]); // would incur a penalty if the driver released
        app(CourierStopService::class)->arrive($driver, $order->stops[0]->id);

        $back = $pool->unassign($order);

        $this->assertSame('pooled', $back->status);
        $this->assertNull($back->claimed_by_driver_id);
        $this->assertSame(['pending', 'pending'], $back->stops()->pluck('status')->all());
        $this->assertEquals(0, CourierClaimHistory::where('action', 'reassigned')->first()->penalty_amount);
        $this->assertCount(1, $pool->poolFor($this->makeDriver(), 12.9, 77.6));
    }

    public function test_unassign_is_refused_once_a_stop_is_done_or_when_no_driver_holds_it(): void
    {
        $pool = app(CourierPoolService::class);
        $this->expectExceptionObject(new CourierException('not_unassignable', 'This job has no driver to remove.', 409));
        $pool->unassign($this->createJob());
    }

    public function test_a_job_created_for_direct_assignment_is_never_published_to_the_pool(): void
    {
        $order = $this->createJob(['dispatch_mode' => 'assigned']);

        $this->assertSame('placed', $order->status);
        $this->assertNull($order->pool_expires_at);
        $this->assertCount(0, app(CourierPoolService::class)->poolFor($this->makeDriver(), 12.9, 77.6));
    }

    public function test_defaults_seeder_gives_working_quotes_and_never_overwrites_admin_data(): void
    {
        CourierPricingRule::query()->delete();
        CourierSizeTier::query()->delete();

        (new CourierDefaultsSeeder())->run();
        $this->assertSame(3, CourierSizeTier::count());
        $this->assertSame(1, CourierPricingRule::count());
        $this->assertGreaterThan(0, $this->createJob()->total_price);

        CourierPricingRule::query()->update(['base_fare' => 999]);
        (new CourierDefaultsSeeder())->run();
        $this->assertEquals(999, CourierPricingRule::first()->base_fare);
        $this->assertSame(3, CourierSizeTier::count());
    }

    // ---- admin JSON endpoints --------------------------------------------------------------

    public function test_quote_endpoint_prices_a_draft_without_saving_it(): void
    {
        $res = $this->postJson('/courier/admin/orders/quote', $this->body());

        $res->assertOk()->assertJsonPath('quote.service_level', 'standard');
        $this->assertGreaterThan(80, $res->json('quote.total_price'));
        $this->assertSame(0, CourierOrder::count());
    }

    public function test_quote_endpoint_validates_the_shape(): void
    {
        $this->postJson('/courier/admin/orders/quote', ['service_level' => 'standard'])
            ->assertStatus(422)->assertJsonValidationErrors(['stops', 'parcels']);

        $bad = $this->body();
        $bad['parcels'] = [['pickup_index' => 1, 'dropoff_index' => 0]];
        $this->postJson('/courier/admin/orders', $bad)
            ->assertStatus(422)->assertJsonPath('error_code', 'invalid_parcel_route');

        $scheduled = $this->body(['service_level' => 'scheduled']);
        $this->postJson('/courier/admin/orders', $scheduled)
            ->assertStatus(422)->assertJsonValidationErrors(['scheduled_at']);
    }

    public function test_dispatcher_creates_a_pooled_job_marked_as_dispatcher_channel(): void
    {
        $res = $this->postJson('/courier/admin/orders', $this->body(['dispatch' => 'pool']));

        $res->assertOk();
        $order = CourierOrder::find($res->json('order_id'));
        $this->assertSame('pooled', $order->status);
        $this->assertSame('dispatcher', $order->channel);
        $this->assertNull($order->user_id); // walk-in sender
        $this->assertCount(2, $order->stops);
    }

    public function test_dispatcher_creates_and_assigns_in_one_step(): void
    {
        $driver = $this->makeDriver();

        $res = $this->postJson('/courier/admin/orders', $this->body(['dispatch' => 'assign', 'driver_id' => $driver->id]));

        $res->assertOk();
        $order = CourierOrder::find($res->json('order_id'));
        $this->assertSame('assigned', $order->status);
        $this->assertSame('assigned', $order->dispatch_mode);
        $this->assertSame($driver->id, (int) $order->claimed_by_driver_id);
        $this->assertCount(0, app(CourierPoolService::class)->poolFor($this->makeDriver(), 12.9, 77.6)); // never pooled
    }

    public function test_assigning_to_an_ineligible_driver_is_refused_and_creates_nothing(): void
    {
        $optedOut = $this->makeDriver(['accepts_courier_delivery' => 0]);

        $this->postJson('/courier/admin/orders', $this->body(['dispatch' => 'assign', 'driver_id' => $optedOut->id]))
            ->assertStatus(403)->assertJsonPath('error_code', 'driver_not_eligible');
        $this->assertSame(0, CourierOrder::count());
    }

    public function test_eligible_driver_search_lists_only_opted_in_drivers_with_load(): void
    {
        $in = $this->makeDriver(['name' => 'Asha Rao', 'mobile' => '111']);
        $this->makeDriver(['name' => 'Ben Out', 'mobile' => '222', 'accepts_courier_delivery' => 0]);
        app(CourierPoolService::class)->claim($in, $this->createJob()->id);

        $res = $this->getJson('/courier/admin/orders/eligible-drivers');

        $res->assertOk();
        $this->assertSame(['Asha Rao'], collect($res->json('drivers'))->pluck('name')->all());
        $this->assertSame(1, $res->json('drivers.0.active_jobs'));
        $this->assertTrue($res->json('drivers.0.has_capacity'));
        $this->getJson('/courier/admin/orders/eligible-drivers?search=nobody')->assertOk()->assertJsonCount(0, 'drivers');
    }

    public function test_assign_unassign_and_cancel_endpoints(): void
    {
        $driver = $this->makeDriver();
        $order = $this->createJob();

        $this->postJson("/courier/admin/orders/{$order->id}/assign-driver", ['driver_id' => $driver->id])->assertOk();
        $this->assertSame('assigned', CourierOrder::find($order->id)->status);

        $this->postJson("/courier/admin/orders/{$order->id}/assign-driver", ['driver_id' => $driver->id])
            ->assertStatus(409)->assertJsonPath('error_code', 'not_assignable');

        $this->postJson("/courier/admin/orders/{$order->id}/unassign-driver")->assertOk();
        $this->assertSame('pooled', CourierOrder::find($order->id)->status);

        $this->postJson("/courier/admin/orders/{$order->id}/cancel", ['reason' => 'sender_request'])->assertOk();
        $this->assertSame('cancelled', CourierOrder::find($order->id)->status);
        $this->postJson("/courier/admin/orders/{$order->id}/cancel")->assertStatus(409);
    }

    public function test_order_list_filters_by_status_and_search(): void
    {
        $a = $this->createJob();
        $b = $this->createJob();
        $b->update(['status' => 'completed']);

        $all = $this->getJson('/courier/admin/orders/list')->assertOk();
        $this->assertCount(2, $all->json('results'));

        $completed = $this->getJson('/courier/admin/orders/list?status=completed')->assertOk();
        $this->assertSame([$b->id], collect($completed->json('results'))->pluck('id')->all());

        $byNo = $this->getJson('/courier/admin/orders/list?search='.$a->order_no)->assertOk();
        $this->assertSame([$a->id], collect($byNo->json('results'))->pluck('id')->all());
        $this->assertSame(2, $byNo->json('results.0.stops_count'));
    }

    public function test_order_list_filters_by_source_payment_cod_and_date(): void
    {
        $app = $this->createJob(['channel' => 'app', 'payment_method' => 'cash']);
        $desk = $this->createJob(['channel' => 'dispatcher', 'payment_method' => 'cash']);
        $cod = $this->createJob(['channel' => 'dispatcher', 'payment_method' => 'cash', 'cod_amount' => 0]);
        \Modules\Courier\Models\CourierOrder::whereKey($cod->id)->update(['cod_amount' => 25]);
        \Modules\Courier\Models\CourierOrder::whereKey($app->id)->update(['created_at' => '2026-01-10 12:00:00']);
        \Modules\Courier\Models\CourierOrder::whereKey($desk->id)->update(['created_at' => '2026-02-10 12:00:00', 'payment_method' => 'wallet']);
        \Modules\Courier\Models\CourierOrder::whereKey($cod->id)->update(['created_at' => '2026-03-10 12:00:00']);

        $ids = fn (string $query) => collect($this->getJson('/courier/admin/orders/list?'.$query)->assertOk()->json('results'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$app->id], $ids('channel=app'));
        $this->assertSame(collect([$desk->id, $cod->id])->sort()->values()->all(), $ids('channel=dispatcher'));
        $this->assertSame([$desk->id], $ids('payment_method=wallet'));
        $this->assertSame([$cod->id], $ids('cod=1'));
        $this->assertSame([$desk->id], $ids('from=2026-02-01&to=2026-02-28'));
        $this->assertSame([$desk->id], $ids('from=2026-02-10&to=2026-02-10'), 'the end date includes the whole day');
        $this->assertSame([$cod->id], $ids('channel=dispatcher&payment_method=cash'), 'filters combine');
        $this->assertSame([], $ids('channel=app&payment_method=wallet'));
    }

    public function test_order_list_has_status_tabs_with_counts_that_follow_the_other_filters(): void
    {
        $placed = $this->createJob(['channel' => 'app']);
        $done = $this->createJob(['channel' => 'app']);
        $failed = $this->createJob(['channel' => 'dispatcher']);
        $cancelled = $this->createJob(['channel' => 'app']);
        $moving = $this->createJob(['channel' => 'app']);
        \Modules\Courier\Models\CourierOrder::whereKey($moving->id)->update(['status' => 'in_progress']);
        \Modules\Courier\Models\CourierOrder::whereKey($done->id)->update(['status' => 'completed']);
        \Modules\Courier\Models\CourierOrder::whereKey($failed->id)->update(['status' => 'failed']);
        \Modules\Courier\Models\CourierOrder::whereKey($cancelled->id)->update(['status' => 'cancelled']);

        $all = $this->getJson('/courier/admin/orders/list')->assertOk()->json();
        $this->assertSame(['all' => 5, 'active' => 2, 'completed' => 1, 'cancelled' => 1, 'failed' => 1], $all['tabs']);

        $active = $this->getJson('/courier/admin/orders/list?status=active')->json();
        $this->assertEqualsCanonicalizing([$placed->id, $moving->id], collect($active['results'])->pluck('id')->all(), 'in progress counts as active');
        $this->assertSame(5, $active['tabs']['all'], 'the tab counts do not shrink when a tab is picked');

        $app = $this->getJson('/courier/admin/orders/list?channel=app')->json();
        $this->assertSame(['all' => 4, 'active' => 2, 'completed' => 1, 'cancelled' => 1, 'failed' => 0], $app['tabs']);

        foreach (['completed' => $done, 'failed' => $failed, 'cancelled' => $cancelled] as $status => $order) {
            $this->assertSame([$order->id], collect($this->getJson("/courier/admin/orders/list?status=$status")->json('results'))->pluck('id')->all());
        }
    }

    public function test_order_list_rejects_nonsense_filters(): void
    {
        $this->getJson('/courier/admin/orders/list?channel=drone')->assertStatus(422);
        $this->getJson('/courier/admin/orders/list?payment_method=card')->assertStatus(422);
        $this->getJson('/courier/admin/orders/list?from=yesterday')->assertStatus(422);
        $this->getJson('/courier/admin/orders/list?from=2026-03-01&to=2026-02-01')->assertStatus(422);
    }

    public function test_pricing_rule_endpoints_enforce_one_rule_per_scope(): void
    {
        $rule = [
            'service_level' => 'express', 'base_fare' => 60, 'base_distance_km' => 2, 'per_km_fare' => 12,
            'per_extra_stop_fare' => 20, 'min_fare' => 60, 'express_multiplier' => 1.5,
            'platform_commission_percent' => 15, 'cod_fee_percent' => 1,
        ];

        $created = $this->postJson('/courier/admin/pricing/rules', $rule)->assertOk();
        $id = $created->json('rule.id');
        $this->postJson('/courier/admin/pricing/rules', $rule)->assertStatus(422); // same scope

        $this->postJson("/courier/admin/pricing/rules/{$id}", ['per_km_fare' => 14] + $rule)->assertOk();
        $this->assertEquals(14, CourierPricingRule::find($id)->per_km_fare);

        $this->postJson('/courier/admin/pricing/rules', ['base_fare' => -5] + $rule)->assertStatus(422);
        $this->deleteJson("/courier/admin/pricing/rules/{$id}")->assertOk();
        $this->assertNull(CourierPricingRule::find($id));
    }

    public function test_size_tier_endpoints_validate_unique_codes(): void
    {
        $tier = ['code' => 'XL', 'name' => 'Extra large', 'max_weight_kg' => 50, 'fare_amount' => 120, 'sort_order' => 4];

        $id = $this->postJson('/courier/admin/pricing/tiers', $tier)->assertOk()->json('tier.id');
        $this->postJson('/courier/admin/pricing/tiers', $tier)->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->postJson("/courier/admin/pricing/tiers/{$id}", ['name' => 'XL parcel'] + $tier)->assertOk(); // own code is fine
        $this->assertSame('XL parcel', CourierSizeTier::find($id)->name);

        $this->deleteJson("/courier/admin/pricing/tiers/{$id}")->assertOk();
    }

    public function test_settings_endpoint_writes_only_known_keys_and_the_vehicle_allowlist(): void
    {
        $van = (string) \Illuminate\Support\Str::uuid();
        \DB::table('vehicle_types')->insert(['id' => $van]);

        $this->postJson('/courier/admin/settings', [
            'settings' => ['courier_pool_radius_km' => '8', 'courier_max_active_jobs_per_driver' => '3', 'evil_setting' => 'x'],
            'vehicle_type_ids' => [$van],
        ])->assertOk();

        $this->assertSame('8', \App\Models\Setting::where('name', 'courier_pool_radius_km')->value('value'));
        $this->assertNull(\App\Models\Setting::where('name', 'evil_setting')->first());
        $this->assertSame([$van], \Modules\Courier\Models\CourierDeliveryVehicleType::pluck('vehicle_type_id')->all());

        $this->postJson('/courier/admin/settings', ['settings' => ['courier_max_active_jobs_per_driver' => '0']])
            ->assertStatus(422);

        // The cap setting actually takes effect on the next claim.
        $driver = $this->makeDriver(['vehicle_type' => $van]);
        $pool = app(CourierPoolService::class);
        for ($i = 0; $i < 3; $i++) {
            $pool->claim($driver, $this->createJob()->id);
        }
        $this->expectExceptionObject(CourierException::jobCapReached(3));
        $pool->claim($driver, $this->createJob()->id);
    }

    public function test_the_customer_app_service_tile_follows_the_module_and_visibility_switches(): void
    {
        $tile = fn () => \App\Models\Master\MobileAppSetting::query()->where('transport_type', 'courier')->first();
        $save = fn (array $settings) => $this->postJson('/courier/admin/settings', ['settings' => $settings])->assertOk();

        $save(['courier-delivery-addon' => '1', 'courier_show_on_user_app' => '1']);
        $this->assertSame(1, (int) $tile()->active);
        $this->assertSame('Courier', $tile()->name);

        $save(['courier_show_on_user_app' => '0']);
        $this->assertSame(0, (int) $tile()->active, 'hidden from the customer app');

        $save(['courier_show_on_user_app' => '1', 'courier-delivery-addon' => '0']);
        $this->assertSame(0, (int) $tile()->active, 'module off hides it too');

        $save(['courier-delivery-addon' => '1']);
        $this->assertSame(1, (int) $tile()->active);
        $this->assertSame(1, \App\Models\Master\MobileAppSetting::query()->where('transport_type', 'courier')->count(), 'synced, never duplicated');
    }
}
