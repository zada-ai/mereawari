<?php

namespace Tests\Feature\Courier;

use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierCancellationReason;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;

class CourierCancellationReasonTest extends CourierTestCase
{
    private array $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $this->setting('courier-delivery-addon', '1');
        $this->setting('food_cod_outstanding_limit', '1000');
        $this->seedPricing();
    }

    private function job($user, string $method = 'cash', array $extra = []): CourierOrder
    {
        return app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $user->id, 'payment_method' => $method] + $extra);
    }

    private function reason(string $code, array $labels = ['en' => 'Label'], array $attrs = []): CourierCancellationReason
    {
        $r = CourierCancellationReason::query()->create(['code' => $code, 'actor' => 'customer', 'active' => true, 'sort_order' => 50] + $attrs);
        foreach ($labels as $locale => $label) {
            $r->translations()->create(['locale' => $locale, 'label' => $label]);
        }

        return $r;
    }

    // ---- the list ---------------------------------------------------------------------------

    public function test_the_migration_seeds_customer_reasons_in_all_four_languages(): void
    {
        $reasons = CourierCancellationReason::query()->with('translations')->where('actor', 'customer')->orderBy('sort_order')->get();

        $this->assertSame(['changed_mind', 'booked_by_mistake', 'wrong_details', 'found_other_option', 'taking_too_long', 'other'], $reasons->pluck('code')->all());
        foreach ($reasons as $r) {
            $this->assertEqualsCanonicalizing(['en', 'es', 'ar', 'fr'], $r->translations->pluck('locale')->all(), $r->code);
        }
        $this->assertTrue($reasons->firstWhere('code', 'other')->requires_note);
        $this->assertFalse($reasons->firstWhere('code', 'changed_mind')->requires_note);
    }

    public function test_the_app_gets_active_reasons_in_its_language_in_order(): void
    {
        $me = $this->makeCustomer();
        Sanctum::actingAs($me);
        CourierCancellationReason::query()->where('code', 'taking_too_long')->update(['active' => false]);
        $this->reason('german_only', ['de' => 'Nur Deutsch'], ['sort_order' => 99]);

        $es = $this->getJson('/api/v1/courier/cancellation-reasons', ['Accept-Language' => 'es-ES,es;q=0.9'])->assertOk()->json('data');

        $this->assertSame('Cambié de opinión', $es['reasons'][0]['label']);
        $this->assertSame('changed_mind', $es['reasons'][0]['code']);
        $this->assertNotContains('taking_too_long', array_column($es['reasons'], 'code'), 'switched off');
        $this->assertFalse($es['reason_required']);
        $this->assertTrue(collect($es['reasons'])->firstWhere('code', 'other')['requires_note']);
        $fallback = collect($es['reasons'])->firstWhere('code', 'german_only');
        $this->assertSame('Nur Deutsch', $fallback['label'], 'no Spanish or English label: whatever exists, never blank');
    }

    public function test_the_booking_config_carries_the_reasons_too(): void
    {
        Sanctum::actingAs($this->makeCustomer());

        $data = $this->getJson('/api/v1/courier/config?lang=fr')->assertOk()->json('data.cancellation');

        $this->assertSame('J’ai changé d’avis', $data['reasons'][0]['label']);
        $this->assertFalse($data['reason_required']);
    }

    // ---- cancelling with a reason -----------------------------------------------------------

    public function test_a_chosen_reason_is_kept_and_a_note_is_asked_for_when_the_reason_says_so(): void
    {
        $me = $this->makeCustomer();
        Sanctum::actingAs($me);
        $order = $this->job($me);

        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => 'other'])
            ->assertStatus(422)->assertJsonPath('error_code', 'cancel_note_required');
        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => 'other', 'note' => 'ab'])
            ->assertStatus(422)->assertJsonPath('error_code', 'cancel_note_required');
        $this->assertNotSame('cancelled', CourierOrder::find($order->id)->status, 'refused, so still open');

        $res = $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => 'other', 'note' => '  My friend is bringing it  '])->assertOk();

        $fresh = CourierOrder::find($order->id);
        $this->assertSame('cancelled', $fresh->status);
        $this->assertSame('other', $fresh->cancellation_reason_code);
        $this->assertSame('My friend is bringing it', $fresh->cancellation_note);
        $this->assertSame('customer', $fresh->cancelled_by);
        $this->assertSame('other', $res->json('data.cancellation.reason_code'));
        $this->assertSame('Something else', $res->json('data.cancellation.reason_label'));
        $this->assertSame('My friend is bringing it', $res->json('data.cancellation.note'));
    }

    public function test_an_unknown_or_switched_off_reason_is_refused(): void
    {
        $me = $this->makeCustomer();
        Sanctum::actingAs($me);
        $order = $this->job($me);
        CourierCancellationReason::query()->where('code', 'changed_mind')->update(['active' => false]);

        foreach (['made_up', 'changed_mind', 'dispatcher_cancelled'] as $code) {
            $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => $code])
                ->assertStatus(422)->assertJsonPath('error_code', 'invalid_cancel_reason');
        }
        $this->assertNotSame('cancelled', CourierOrder::find($order->id)->status);
    }

    public function test_older_apps_that_send_nothing_or_the_old_fixed_code_still_cancel(): void
    {
        $me = $this->makeCustomer();
        Sanctum::actingAs($me);
        $a = $this->job($me);
        $b = $this->job($me);

        $this->postJson("/api/v1/courier/orders/{$a->id}/cancel")->assertOk();
        $this->postJson("/api/v1/courier/orders/{$b->id}/cancel", ['reason' => 'customer_cancelled'])->assertOk();

        $this->assertSame('customer_cancelled', CourierOrder::find($a->id)->cancellation_reason_code);
        $this->assertSame('customer_cancelled', CourierOrder::find($b->id)->cancellation_reason_code);
    }

    public function test_when_a_reason_is_required_nothing_is_accepted_without_one(): void
    {
        $this->setting('courier_cancel_reason_required', '1');
        $me = $this->makeCustomer();
        Sanctum::actingAs($me);
        $order = $this->job($me);

        $this->assertTrue($this->getJson('/api/v1/courier/cancellation-reasons')->json('data.reason_required'));
        foreach ([[], ['reason' => 'customer_cancelled'], ['reason' => '']] as $body) {
            $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", $body)->assertStatus(422)->assertJsonPath('error_code', 'cancel_reason_required');
        }

        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => 'booked_by_mistake'])->assertOk();
        $this->assertSame('booked_by_mistake', CourierOrder::find($order->id)->cancellation_reason_code);
    }

    public function test_a_dispatcher_or_the_system_cancelling_needs_no_customer_reason(): void
    {
        $this->setting('courier_cancel_reason_required', '1');
        $order = $this->job($this->makeCustomer());

        app(CourierOrderService::class)->cancel($order, 'dispatcher_cancelled', 'dispatcher');

        $this->assertSame('dispatcher_cancelled', CourierOrder::find($order->id)->cancellation_reason_code);
    }

    public function test_the_job_shows_no_cancellation_block_until_it_is_cancelled(): void
    {
        $me = $this->makeCustomer();
        Sanctum::actingAs($me);
        $order = $this->job($me);

        $this->assertNull($this->getJson("/api/v1/courier/orders/{$order->id}")->json('data.cancellation'));
    }

    // ---- the quote --------------------------------------------------------------------------

    private function claimedWalletJob($me, int $minutesAgo, float $tip = 0): CourierOrder
    {
        $order = $this->job($me, 'wallet', ['tip_amount' => $tip]);
        app(CourierPoolService::class)->claim($this->makeDriver(), $order->id);
        CourierOrder::whereKey($order->id)->update(['claimed_at' => now()->subMinutes($minutesAgo)]);

        return CourierOrder::find($order->id);
    }

    public function test_the_quote_says_what_comes_back_before_a_driver_has_taken_the_job(): void
    {
        $me = $this->makeCustomer(1000);
        Sanctum::actingAs($me);
        $order = $this->job($me, 'wallet');

        $q = $this->postJson("/api/v1/courier/orders/{$order->id}/cancellation-quote")->assertOk()->json('data');

        $this->assertTrue($q['can_cancel']);
        $this->assertEquals(0, $q['fee']);
        $this->assertEquals($order->total_price, $q['refund_total']);
        $this->assertSame('wallet', $q['refund_to']);
        $this->assertNull($q['free_until']);
    }

    public function test_the_quote_shows_the_fee_after_the_free_window_and_matches_what_cancelling_does(): void
    {
        $this->setting('courier_cancel_fee_enabled', '1');
        $this->setting('courier_cancel_fee_percent', '20');
        $this->setting('courier_cancel_free_minutes', '2');
        $me = $this->makeCustomer(1000);
        Sanctum::actingAs($me);
        $order = $this->claimedWalletJob($me, 10);
        $before = $this->walletBalance($me->id);

        $q = $this->postJson("/api/v1/courier/orders/{$order->id}/cancellation-quote")->assertOk()->json('data');

        $fee = round((float) $order->total_price * 0.2, 2);
        $this->assertEquals($fee, $q['fee']);
        $this->assertEquals(round((float) $order->total_price - $fee, 2), $q['refund_total']);
        $this->assertEquals($before, $this->walletBalance($me->id), 'asking costs nothing and changes nothing');

        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => 'changed_mind'])->assertOk();
        $this->assertEqualsWithDelta($before + $q['refund_total'], $this->walletBalance($me->id), 0.01, 'the quote was right');
    }

    public function test_a_free_window_still_running_is_announced_with_its_end(): void
    {
        $this->setting('courier_cancel_fee_enabled', '1');
        $this->setting('courier_cancel_free_minutes', '5');
        $me = $this->makeCustomer(1000);
        Sanctum::actingAs($me);
        $order = $this->claimedWalletJob($me, 1);

        $q = $this->postJson("/api/v1/courier/orders/{$order->id}/cancellation-quote")->assertOk()->json('data');

        $this->assertEquals(0, $q['fee']);
        $this->assertNotNull($q['free_until']);
        $this->assertEqualsWithDelta(now()->addMinutes(4)->timestamp, strtotime($q['free_until']), 5);
    }

    public function test_a_held_tip_comes_back_in_full_on_top_of_the_fare_less_the_fee(): void
    {
        $this->setting('courier_cancel_fee_enabled', '1');
        $this->setting('courier_cancel_fee_percent', '20');
        $this->setting('courier_cancel_free_minutes', '2');
        $me = $this->makeCustomer(1000);
        Sanctum::actingAs($me);
        $order = $this->claimedWalletJob($me, 10, 30);

        $q = $this->postJson("/api/v1/courier/orders/{$order->id}/cancellation-quote")->assertOk()->json('data');

        $this->assertEquals(30, $q['tip_refund']);
        $this->assertEquals(round($q['refund'] + 30, 2), $q['refund_total']);
        $before = $this->walletBalance($me->id);
        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => 'changed_mind'])->assertOk();
        $this->assertEqualsWithDelta($before + $q['refund_total'], $this->walletBalance($me->id), 0.01);
    }

    public function test_a_cash_job_has_nothing_to_refund_and_no_fee(): void
    {
        $me = $this->makeCustomer();
        Sanctum::actingAs($me);
        $order = $this->job($me, 'cash');

        $q = $this->postJson("/api/v1/courier/orders/{$order->id}/cancellation-quote")->assertOk()->json('data');

        $this->assertTrue($q['can_cancel']);
        $this->assertEquals(0, $q['fee']);
        $this->assertEquals(0, $q['refund_total']);
        $this->assertNull($q['refund_to']);
    }

    public function test_a_job_that_can_no_longer_be_cancelled_says_so_and_only_the_owner_can_ask(): void
    {
        $me = $this->makeCustomer(1000);
        $order = $this->claimedWalletJob($me, 10);
        $driver = CourierOrder::find($order->id)->driver;
        $stop = $order->stops()->first();
        $this->arriveAt($driver, $stop);
        app(\Modules\Courier\Services\CourierStopService::class)->complete($driver, $stop->id);
        Sanctum::actingAs($me);

        $q = $this->postJson("/api/v1/courier/orders/{$order->id}/cancellation-quote")->assertOk()->json('data');
        $this->assertFalse($q['can_cancel']);
        $this->assertEquals(0, $q['refund_total']);

        Sanctum::actingAs($this->makeCustomer());
        $this->postJson("/api/v1/courier/orders/{$order->id}/cancellation-quote")->assertNotFound();
    }

    // ---- admin ------------------------------------------------------------------------------

    private function languages(): void
    {
        Schema::create('languages', function ($t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->string('code')->nullable();
            $t->string('direction')->nullable();
            $t->boolean('active')->default(true);
            $t->boolean('default_status')->default(false);
            $t->timestamps();
        });
        Schema::create('third_party_settings', function ($t) {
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

    public function test_admin_creates_edits_and_switches_off_a_reason(): void
    {
        $this->withoutMiddleware();
        $this->languages();

        $res = $this->postJson('/courier/admin/cancellation-reasons', [
            'code' => 'price_too_high', 'requires_note' => false, 'sort_order' => 7,
            'translations' => ['en' => ['label' => 'The price is too high'], 'es' => ['label' => 'El precio es muy alto'], 'xx' => ['label' => 'ignored']],
        ])->assertOk();
        $id = $res->json('reason.id');
        $reason = CourierCancellationReason::query()->findOrFail($id);
        $this->assertSame('customer', $reason->actor);
        $this->assertSame(['en', 'es'], $reason->translations()->orderBy('locale')->pluck('locale')->all(), 'unknown languages are dropped');

        $this->postJson("/courier/admin/cancellation-reasons/$id", [
            'code' => 'price_too_high', 'requires_note' => true, 'active' => false,
            'translations' => ['en' => ['label' => 'Too expensive'], 'es' => ['label' => '']],
        ])->assertOk();

        $reason->refresh();
        $this->assertTrue($reason->requires_note);
        $this->assertFalse($reason->active);
        $this->assertSame(['en'], $reason->translations()->pluck('locale')->all(), 'a cleared language falls back to the default');
        $this->assertSame('Too expensive', $reason->label('en'));
    }

    public function test_admin_input_is_validated(): void
    {
        $this->withoutMiddleware();
        $this->languages();

        $this->postJson('/courier/admin/cancellation-reasons', ['code' => 'changed_mind', 'translations' => ['en' => ['label' => 'Dup']]])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/courier/admin/cancellation-reasons', ['code' => 'Bad Code', 'translations' => ['en' => ['label' => 'x']]])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/courier/admin/cancellation-reasons', ['code' => 'customer_cancelled', 'translations' => ['en' => ['label' => 'x']]])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/courier/admin/cancellation-reasons', ['code' => 'fine_code', 'translations' => ['es' => ['label' => 'Solo']]])
            ->assertStatus(422)->assertJsonPath('alertMessage', 'A label in the default language (en) is required.');
    }

    public function test_a_reason_in_use_cannot_be_deleted_but_an_unused_one_can(): void
    {
        $this->withoutMiddleware();
        $me = $this->makeCustomer();
        Sanctum::actingAs($me);
        $order = $this->job($me);
        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => 'booked_by_mistake'])->assertOk();
        $used = CourierCancellationReason::query()->where('code', 'booked_by_mistake')->first();
        $spare = $this->reason('spare');

        $this->deleteJson("/courier/admin/cancellation-reasons/{$used->id}")->assertStatus(422);
        $this->assertNotNull(CourierCancellationReason::find($used->id));
        $this->deleteJson("/courier/admin/cancellation-reasons/{$spare->id}")->assertOk();
        $this->assertNull(CourierCancellationReason::find($spare->id));
    }

    public function test_the_admin_pages_show_the_reasons_with_use_counts_and_the_cancelled_orders_reason(): void
    {
        $this->withoutMiddleware();
        $this->withoutMiddleware(\App\Http\Middleware\HandleInertiaRequests::class);
        $this->languages();
        $me = $this->makeCustomer();
        Sanctum::actingAs($me);
        $order = $this->job($me);
        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => 'other', 'note' => 'Sending it myself'])->assertOk();

        $page = $this->get('/courier/admin/cancellation-reasons', $this->inertia)->assertOk()->json('props');
        $this->assertSame(6, count($page['reasons']));
        $this->assertSame(1, collect($page['reasons'])->firstWhere('code', 'other')['used']);
        $this->assertSame(0, collect($page['reasons'])->firstWhere('code', 'changed_mind')['used']);

        $cancellation = $this->get("/courier/admin/orders/view/{$order->id}", $this->inertia)->assertOk()->json('props.order.cancellation');
        $this->assertSame('customer', $cancellation['by']);
        $this->assertSame('Something else', $cancellation['reason_label']);
        $this->assertSame('Sending it myself', $cancellation['note']);
    }
}
