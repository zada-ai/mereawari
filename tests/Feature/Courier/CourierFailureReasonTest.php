<?php

namespace Tests\Feature\Courier;

use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierCancellationReason;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierStop;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

class CourierFailureReasonTest extends CourierTestCase
{
    private $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('courier-delivery-addon', '1');
        $userId = \DB::table('users')->insertGetId(['name' => 'Drv', 'mobile' => '9']);
        $this->driver = $this->makeDriver(['user_id' => $userId]);
        Sanctum::actingAs(\App\Models\User::findOrFail($userId));
    }

    private function claimed(): CourierOrder
    {
        return app(CourierPoolService::class)->claim($this->driver, $this->createJob(['payment_method' => 'cash'])->id);
    }

    private function stop(CourierOrder $order, string $type): CourierStop
    {
        $stop = $order->stops()->where('type', $type)->first();
        // a drop-off can only be reached after the pickup
        if ($type === 'dropoff') {
            $pickup = $order->stops()->where('type', 'pickup')->first();
            $this->arriveAt($this->driver, $pickup);
            app(CourierStopService::class)->complete($this->driver, $pickup->id);
        }
        $this->arriveAt($this->driver, $stop);

        return $stop;
    }

    private function failApi(CourierStop $stop, string $code, ?string $note = null)
    {
        return $this->postJson("/api/v1/courier/driver/stops/{$stop->id}/fail", ['reason_code' => $code] + ($note ? ['note' => $note] : []));
    }

    // ---- the list ---------------------------------------------------------------------------

    public function test_the_migration_seeds_the_built_in_driver_reasons_in_all_four_languages(): void
    {
        $system = CourierCancellationReason::query()->where('actor', 'driver')->where('is_system', true)->orderBy('sort_order')->get();

        $this->assertSame(['sender_unavailable', 'recipient_unavailable', 'wrong_address', 'recipient_refused', 'other'], $system->pluck('code')->all());
        $this->assertSame(['pickup', 'dropoff', 'both', 'dropoff', 'both'], $system->pluck('applies_to')->all());
        foreach ($system as $r) {
            $this->assertSame(['ar', 'en', 'es', 'fr'], $r->translations()->orderBy('locale')->pluck('locale')->all(), $r->code);
        }
    }

    public function test_the_driver_app_gets_the_active_reasons_in_its_language(): void
    {
        $this->addDriverReason('vehicle_breakdown', 'both', true);
        CourierCancellationReason::query()->where('code', 'recipient_refused')->where('actor', 'driver')->update(['active' => false]);

        $en = $this->getJson('/api/v1/courier/driver/failure-reasons')->assertOk()->json('data.reasons');
        $es = $this->withHeaders(['Accept-Language' => 'es'])->getJson('/api/v1/courier/driver/failure-reasons')->json('data.reasons');

        $this->assertSame(['sender_unavailable', 'recipient_unavailable', 'wrong_address', 'other', 'vehicle_breakdown'], array_column($en, 'code'));
        $byCode = collect($en)->keyBy('code');
        $this->assertSame('Sender unavailable', $byCode['sender_unavailable']['label']);
        $this->assertSame('pickup', $byCode['sender_unavailable']['applies_to']);
        $this->assertTrue($byCode['vehicle_breakdown']['requires_note']);
        $this->assertSame('vehicle_breakdown', $byCode['vehicle_breakdown']['label'], 'no wording yet: the code stands in');
        $this->assertSame('Remitente no disponible', collect($es)->firstWhere('code', 'sender_unavailable')['label']);
    }

    // ---- what the server accepts ------------------------------------------------------------

    public function test_a_built_in_reason_is_accepted_and_recorded(): void
    {
        $order = $this->claimed();
        $stop = $this->stop($order, 'pickup');

        $this->failApi($stop, 'sender_unavailable')->assertOk();

        $this->assertSame('sender_unavailable', $stop->fresh()->failure_reason_code);
    }

    public function test_an_unknown_reason_is_refused_and_the_stop_stays_open(): void
    {
        $order = $this->claimed();
        $stop = $this->stop($order, 'pickup');

        $this->failApi($stop, 'i_just_felt_like_it')->assertStatus(422)->assertJsonPath('error_code', 'invalid_failure_reason');

        $this->assertSame('arrived', $stop->fresh()->status);
        $this->assertNull($stop->fresh()->failure_reason_code);
    }

    public function test_a_reason_the_customer_list_has_is_not_a_driver_reason(): void
    {
        $order = $this->claimed();
        $stop = $this->stop($order, 'pickup');

        $this->failApi($stop, 'changed_mind')->assertStatus(422)->assertJsonPath('error_code', 'invalid_failure_reason');
    }

    public function test_an_added_reason_works_only_where_it_is_offered(): void
    {
        $this->addDriverReason('gate_locked', 'dropoff');
        $order = $this->claimed();
        $pickup = $this->stop($order, 'pickup');

        $this->failApi($pickup, 'gate_locked')->assertStatus(422)->assertJsonPath('error_code', 'invalid_failure_reason');

        $order2 = $this->claimed();
        $dropoff = $this->stop($order2, 'dropoff');
        $this->failApi($dropoff, 'gate_locked')->assertOk();
        $this->assertSame('gate_locked', $dropoff->fresh()->failure_reason_code);
    }

    public function test_an_added_reason_that_asks_for_a_note_needs_one_but_built_in_ones_never_do(): void
    {
        $this->addDriverReason('vehicle_breakdown', 'both', true);
        $order = $this->claimed();
        $stop = $this->stop($order, 'pickup');

        $this->failApi($stop, 'vehicle_breakdown')->assertStatus(422)->assertJsonPath('error_code', 'failure_note_required');
        $this->failApi($stop, 'vehicle_breakdown', 'ab')->assertStatus(422);
        $this->failApi($stop, 'vehicle_breakdown', 'Flat tyre on the ring road')->assertOk();

        CourierCancellationReason::query()->where('actor', 'driver')->where('code', 'other')->update(['requires_note' => true]);
        $order2 = $this->claimed();
        $this->failApi($this->stop($order2, 'pickup'), 'other')->assertOk();
    }

    public function test_a_reason_switched_off_since_the_app_loaded_its_list_is_still_accepted(): void
    {
        $this->addDriverReason('gate_locked');
        $order = $this->claimed();
        $stop = $this->stop($order, 'pickup');
        CourierCancellationReason::query()->where('code', 'gate_locked')->update(['active' => false]);

        $this->failApi($stop, 'gate_locked')->assertOk();
    }

    public function test_an_added_reason_pays_no_call_out_fee_and_starts_no_return(): void
    {
        $this->addDriverReason('gate_locked', 'dropoff');
        $order = $this->claimed();
        $dropoff = $this->stop($order, 'dropoff');

        $this->failApi($dropoff, 'gate_locked')->assertOk();

        $fresh = CourierOrder::find($order->id);
        $this->assertEquals(0, (float) $fresh->callout_fee);
        $this->assertSame(0, CourierOrder::query()->where('return_of_order_id', $order->id)->count());
    }

    public function test_a_retry_of_a_stop_that_already_failed_is_not_re_checked(): void
    {
        $order = $this->claimed();
        $stop = $this->stop($order, 'pickup');
        $this->failApi($stop, 'wrong_address')->assertOk();

        $this->failApi($stop, 'anything_at_all')->assertOk();
        $this->assertSame('wrong_address', $stop->fresh()->failure_reason_code, 'the first answer stands');
    }

    // ---- the admin page ---------------------------------------------------------------------

    private function admin(): void
    {
        $this->withoutMiddleware();
        \Schema::create('languages', function ($t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->string('code')->nullable();
            $t->string('direction')->nullable();
            $t->boolean('active')->default(true);
            $t->boolean('default_status')->default(false);
            $t->timestamps();
        });
        \Schema::create('third_party_settings', function ($t) {
            $t->increments('id');
            $t->string('module')->nullable();
            $t->string('name')->nullable();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        \DB::table('languages')->insert([
            ['name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'active' => 1, 'default_status' => 1],
            ['name' => 'Spanish', 'code' => 'es', 'direction' => 'ltr', 'active' => 1, 'default_status' => 0],
        ]);
    }

    private function body(array $extra = []): array
    {
        return $extra + ['code' => 'gate_locked', 'applies_to' => 'dropoff', 'translations' => ['en' => ['label' => 'Gate is locked'], 'es' => ['label' => 'La puerta está cerrada']]];
    }

    public function test_admin_adds_a_driver_reason(): void
    {
        $this->admin();

        $res = $this->postJson('/courier/admin/failure-reasons', $this->body())->assertOk();

        $r = CourierCancellationReason::query()->findOrFail($res->json('reason.id'));
        $this->assertSame('driver', $r->actor);
        $this->assertSame('dropoff', $r->applies_to);
        $this->assertFalse((bool) $r->is_system);
        $this->assertSame(['en', 'es'], $r->translations()->orderBy('locale')->pluck('locale')->all());
        $this->assertCount(0, CourierCancellationReason::query()->where('actor', 'customer')->where('code', 'gate_locked')->get(), 'the customer list is untouched');
    }

    public function test_a_driver_reason_can_share_a_code_with_a_customer_reason_but_not_with_another_driver_reason(): void
    {
        $this->admin();

        $this->postJson('/courier/admin/failure-reasons', $this->body(['code' => 'changed_mind']))->assertOk();
        $this->postJson('/courier/admin/failure-reasons', $this->body(['code' => 'gate_locked']))->assertOk();
        $this->postJson('/courier/admin/failure-reasons', $this->body(['code' => 'gate_locked']))->assertStatus(422);
        $this->postJson('/courier/admin/cancellation-reasons', $this->body(['code' => 'other']))->assertStatus(422);
    }

    public function test_the_codes_the_system_writes_itself_are_reserved(): void
    {
        $this->admin();

        $this->postJson('/courier/admin/failure-reasons', $this->body(['code' => 'pickup_failed']))->assertStatus(422);
        $this->postJson('/courier/admin/failure-reasons', $this->body(['code' => 'job_cancelled']))->assertStatus(422);
        $this->postJson('/courier/admin/failure-reasons', $this->body(['applies_to' => 'sideways']))->assertStatus(422);
    }

    public function test_a_built_in_reason_can_be_reworded_but_not_renamed_moved_or_switched_off(): void
    {
        $this->admin();
        $r = CourierCancellationReason::query()->where('actor', 'driver')->where('code', 'recipient_refused')->first();

        $this->postJson("/courier/admin/failure-reasons/{$r->id}", $this->body([
            'code' => 'something_else', 'applies_to' => 'pickup', 'active' => false, 'sort_order' => 9,
            'translations' => ['en' => ['label' => 'They said no']],
        ]))->assertOk();

        $r->refresh();
        $this->assertSame('recipient_refused', $r->code);
        $this->assertSame('dropoff', $r->applies_to);
        $this->assertTrue((bool) $r->active);
        $this->assertSame(9, (int) $r->sort_order);
        $this->assertSame('They said no', $r->label('en'));
    }

    public function test_a_built_in_reason_cannot_be_deleted_and_an_added_one_can_until_it_is_used(): void
    {
        $this->admin();
        $builtIn = CourierCancellationReason::query()->where('actor', 'driver')->where('code', 'other')->first();
        $this->deleteJson("/courier/admin/failure-reasons/{$builtIn->id}")->assertStatus(422);
        $this->assertNotNull(CourierCancellationReason::find($builtIn->id));

        $this->addDriverReason('gate_locked', 'dropoff');
        $this->addDriverReason('spare', 'both');
        $gate = CourierCancellationReason::query()->where('code', 'gate_locked')->first();
        $spare = CourierCancellationReason::query()->where('code', 'spare')->first();
        $order = $this->claimed();
        $this->failApi($this->stop($order, 'dropoff'), 'gate_locked')->assertOk();

        $this->deleteJson("/courier/admin/failure-reasons/{$gate->id}")->assertStatus(422);
        $this->deleteJson("/courier/admin/failure-reasons/{$spare->id}")->assertOk();
        $this->assertNull(CourierCancellationReason::find($spare->id));
    }

    public function test_the_driver_routes_cannot_touch_customer_reasons_and_the_other_way_round(): void
    {
        $this->admin();
        $customerReason = CourierCancellationReason::query()->where('actor', 'customer')->first();

        $this->postJson("/courier/admin/failure-reasons/{$customerReason->id}", $this->body())->assertStatus(404);
        $this->deleteJson("/courier/admin/failure-reasons/{$customerReason->id}")->assertStatus(404);
    }

    public function test_customer_cancel_wording_is_not_picked_up_from_a_driver_reason_with_the_same_code(): void
    {
        $this->setting('courier_cancel_reason_required', '0');
        $svc = app(\Modules\Courier\Services\CourierCancellationReasonService::class);

        $this->assertSame('Something else', $svc->labelFor('other', 'en'), 'the customer one, not the driver\'s "Other"');
        $this->assertSame('Other', $svc->labelFor('other', 'en', 'driver'));
        $this->assertNull($svc->labelFor('sender_unavailable', 'en'), 'a driver reason is not a cancellation reason');
    }

    public function test_the_failure_reasons_page_gets_the_driver_list(): void
    {
        $this->admin();
        $request = \Illuminate\Http\Request::create('/courier/admin/failure-reasons', 'GET');
        $this->app->instance('request', $request);

        $page = app(\Modules\Courier\Http\Controllers\Admin\CourierCancellationReasonController::class)->index();
        $props = (new \ReflectionProperty($page, 'props'))->getValue($page);

        $this->assertSame('driver', $props['actor']);
        $codes = collect($props['reasons'])->pluck('code')->all();
        $this->assertContains('sender_unavailable', $codes);
        $this->assertNotContains('changed_mind', $codes);
        $this->assertTrue(collect($props['reasons'])->firstWhere('code', 'other')['is_system']);

        $this->app->instance('request', \Illuminate\Http\Request::create('/courier/admin/cancellation-reasons', 'GET'));
        $page = app(\Modules\Courier\Http\Controllers\Admin\CourierCancellationReasonController::class)->index();
        $props = (new \ReflectionProperty($page, 'props'))->getValue($page);
        $this->assertSame('customer', $props['actor']);
        $this->assertContains('changed_mind', collect($props['reasons'])->pluck('code')->all());
    }
}
