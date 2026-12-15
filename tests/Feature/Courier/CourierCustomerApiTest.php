<?php

namespace Tests\Feature\Courier;

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

class CourierCustomerApiTest extends CourierTestCase
{
    private const ZONE = '11111111-1111-1111-1111-111111111111';

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('courier-delivery-addon', '1');
        $this->setting('courier_require_service_zone', '1');
        \DB::table('zones')->insert(['id' => self::ZONE, 'name' => 'Central', 'active' => true]);
        $this->seedPricing();
        $this->zoneIs(self::ZONE);

        $this->me = $this->makeCustomer(1000);
        Sanctum::actingAs($this->me);
    }

    /** The spatial zone lookup is MySQL-only; the resolver is swapped for a fixed answer. */
    private function zoneIs(?string $zoneId): void
    {
        $this->app->instance(CourierZoneResolver::class, new class($zoneId) extends CourierZoneResolver {
            public function __construct(private ?string $zone) {}

            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return $this->zone;
            }
        });
    }

    private function body(array $overrides = []): array
    {
        return array_merge($this->jobPayload(), ['payment_method' => 'cash', 'client_token' => 'tok-'.uniqid()], $overrides);
    }

    private function place(array $overrides = [])
    {
        return $this->postJson('/api/v1/courier/orders', $this->body($overrides));
    }

    // ---- config & quote ---------------------------------------------------------------------

    public function test_config_lists_tiers_payment_options_and_hides_express_until_priced(): void
    {
        $res = $this->getJson('/api/v1/courier/config')->assertOk();

        $this->assertSame(['standard', 'scheduled'], collect($res->json('data.service_levels'))->pluck('key')->all());
        $this->assertSame(['cash', 'wallet'], $res->json('data.payment_methods'));
        $this->assertEquals(1000, $res->json('data.wallet_balance'));
        $this->assertSame(['S', 'L'], collect($res->json('data.size_tiers'))->pluck('code')->all());

        CourierPricingRule::query()->create(['service_level' => 'express', 'base_fare' => 80, 'active' => true]);
        $express = $this->getJson('/api/v1/courier/config')->json('data.service_levels');
        $this->assertContains('express', collect($express)->pluck('key')->all());
    }

    public function test_quote_uses_the_pickup_zone_rule(): void
    {
        $global = $this->postJson('/api/v1/courier/quote', $this->jobPayload())->assertOk()->json('data.quote.total_price');

        CourierPricingRule::query()->create([
            'zone_id' => self::ZONE, 'service_level' => 'standard', 'base_fare' => 500, 'base_distance_km' => 2,
            'per_km_fare' => 10, 'per_extra_stop_fare' => 15, 'min_fare' => 0, 'active' => true,
        ]);
        $zoned = $this->postJson('/api/v1/courier/quote', $this->jobPayload())->assertOk()->json('data.quote.total_price');

        $this->assertGreaterThan($global + 400, $zoned);
    }

    public function test_pickups_outside_every_zone_are_refused_unless_the_admin_allows_it(): void
    {
        $this->zoneIs(null);

        $this->postJson('/api/v1/courier/quote', $this->jobPayload())
            ->assertStatus(422)->assertJsonPath('error_code', 'outside_service_area');
        $this->place()->assertStatus(422)->assertJsonPath('error_code', 'outside_service_area');
        $this->assertSame(0, CourierOrder::count());

        $this->setting('courier_require_service_zone', '0');
        $this->place()->assertOk();
    }

    // ---- placing orders ---------------------------------------------------------------------

    public function test_a_cash_order_is_placed_for_me_pooled_and_shows_delivery_codes(): void
    {
        $res = $this->place(['notes' => 'Ring twice'])->assertOk();

        $data = $res->json('data');
        $order = CourierOrder::find($data['id']);
        $this->assertSame('app', $order->channel);
        $this->assertSame($this->me->id, (int) $order->user_id);
        $this->assertSame(self::ZONE, $order->zone_id);
        $this->assertSame('pooled', $order->status);
        $this->assertSame('searching', $data['stage']);
        $this->assertFalse($data['is_paid']);
        $this->assertNull($data['driver']);
        $this->assertTrue($data['can_cancel']);

        $dropoff = collect($data['stops'])->firstWhere('type', 'dropoff');
        $this->assertMatchesRegularExpression('/^\d{4}$/', $dropoff['delivery_code']);
        $this->assertNull(collect($data['stops'])->firstWhere('type', 'pickup')['delivery_code']);
    }

    public function test_customer_payload_never_exposes_driver_or_platform_money(): void
    {
        $quote = $this->postJson('/api/v1/courier/quote', $this->jobPayload())->assertOk()->getContent();
        foreach (['driver_amount', 'platform_amount', 'pricing_rule_id'] as $leak) {
            $this->assertStringNotContainsString($leak, $quote, "quote leaked $leak");
        }
        $this->assertGreaterThan(0, json_decode($quote, true)['data']['quote']['total_price']);

        $json = $this->place()->assertOk()->getContent();

        foreach (['driver_amount', 'platform_amount', 'claimed_by_driver_id', 'created_by_admin_id'] as $leak) {
            $this->assertStringNotContainsString($leak, $json);
        }
    }

    public function test_customers_can_ask_for_a_delivery_code_but_not_remove_house_proof(): void
    {
        $this->setting('courier_default_pod_photo', '1');
        $this->setting('courier_default_pod_otp', '0');
        $first = $this->place(['require_delivery_code' => true])->assertOk()->json('data.pod_requirements');
        $this->assertSame(['photo' => true, 'otp' => true, 'signature' => false], $first);

        $this->setting('courier_default_pod_otp', '1');
        $second = $this->place(['require_delivery_code' => false])->assertOk()->json('data.pod_requirements');
        $this->assertTrue($second['otp'], 'a house default cannot be switched off by the customer');
    }

    public function test_wallet_orders_are_charged_and_refused_when_short(): void
    {
        $paid = $this->place(['payment_method' => 'wallet'])->assertOk();
        $this->assertTrue($paid->json('data.is_paid'));
        $this->assertEqualsWithDelta(1000 - $paid->json('data.total_price'), $this->walletBalance($this->me->id), 0.001);

        \App\Models\Payment\UserWallet::query()->where('user_id', $this->me->id)->update(['amount_balance' => 5]);
        $this->place(['payment_method' => 'wallet'])
            ->assertStatus(422)->assertJsonPath('error_code', 'insufficient_wallet');
        $this->assertSame(1, CourierOrder::count());
        $this->assertEquals(5, $this->walletBalance($this->me->id));
    }

    public function test_retrying_with_the_same_token_returns_the_same_job_and_charges_once(): void
    {
        $body = $this->body(['payment_method' => 'wallet', 'client_token' => 'same-token']);

        $first = $this->postJson('/api/v1/courier/orders', $body)->assertOk();
        $balanceAfterFirst = $this->walletBalance($this->me->id);
        $second = $this->postJson('/api/v1/courier/orders', $body)->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, CourierOrder::count());
        $this->assertEquals($balanceAfterFirst, $this->walletBalance($this->me->id));
        $this->assertSame(1, \DB::table('courier_stops')->where('type', 'pickup')->count());

        $this->postJson('/api/v1/courier/orders', ['client_token' => 'other-token'] + $body)->assertOk();
        $this->assertSame(2, CourierOrder::count());
    }

    public function test_the_same_token_from_a_different_customer_is_a_different_order(): void
    {
        $body = $this->body(['client_token' => 'shared']);
        $mine = $this->postJson('/api/v1/courier/orders', $body)->assertOk()->json('data.id');

        Sanctum::actingAs($this->makeCustomer(0, 'Other'));
        $theirs = $this->postJson('/api/v1/courier/orders', $body)->assertOk()->json('data.id');

        $this->assertNotSame($mine, $theirs);
    }

    public function test_bad_requests_are_rejected_with_field_errors(): void
    {
        $this->place(['client_token' => null])->assertStatus(422)->assertJsonValidationErrors(['client_token']);
        $this->place(['payment_method' => 'card'])->assertStatus(422)->assertJsonValidationErrors(['payment_method']);
        $this->place(['service_level' => 'scheduled'])->assertStatus(422)->assertJsonValidationErrors(['scheduled_at']);
        $this->place(['service_level' => 'scheduled', 'scheduled_at' => now()->subHour()->toIso8601String()])
            ->assertStatus(422)->assertJsonValidationErrors(['scheduled_at']);
        $this->place(['payment_method' => 'wallet', 'payer' => 'recipient'])
            ->assertStatus(422)->assertJsonPath('error_code', 'wallet_sender_only');
        $this->assertSame(0, CourierOrder::count());
    }

    public function test_the_addon_switch_blocks_the_api(): void
    {
        $this->setting('courier-delivery-addon', '0');

        $this->getJson('/api/v1/courier/config')->assertStatus(403);
        $this->place()->assertStatus(403);
    }

    // ---- reading & cancelling ---------------------------------------------------------------

    public function test_orders_are_listed_per_customer_with_active_and_past_filters(): void
    {
        $active = $this->place()->json('data.id');
        $done = CourierOrder::find($this->place()->json('data.id'));
        $done->update(['status' => 'completed']);
        Sanctum::actingAs($other = $this->makeCustomer(0, 'Other'));
        $this->place()->assertOk();
        Sanctum::actingAs($this->me);

        $all = $this->getJson('/api/v1/courier/orders')->assertOk();
        $this->assertCount(2, $all->json('data.orders'));
        $this->assertSame(2, $all->json('data.meta.total'));

        $this->assertSame([$active], collect($this->getJson('/api/v1/courier/orders?filter=active')->json('data.orders'))->pluck('id')->all());
        $this->assertSame([$done->id], collect($this->getJson('/api/v1/courier/orders?filter=past')->json('data.orders'))->pluck('id')->all());
    }

    public function test_dispatcher_booked_jobs_appear_in_the_customers_own_list(): void
    {
        $this->createJob(['user_id' => $this->me->id, 'channel' => 'dispatcher']);

        $orders = $this->getJson('/api/v1/courier/orders')->assertOk()->json('data.orders');

        $this->assertCount(1, $orders);
    }

    public function test_other_customers_orders_are_not_readable_or_cancellable(): void
    {
        $id = $this->place()->json('data.id');
        Sanctum::actingAs($this->makeCustomer(0, 'Stranger'));

        $this->getJson("/api/v1/courier/orders/$id")->assertNotFound();
        $this->postJson("/api/v1/courier/orders/$id/cancel")->assertNotFound();
        $this->assertSame('pooled', CourierOrder::find($id)->status);
    }

    public function test_driver_details_and_live_progress_show_up_as_the_job_moves(): void
    {
        $id = $this->place()->json('data.id');
        $driver = $this->makeDriver(['name' => 'Asha Rao', 'mobile' => '98450']);
        $claimed = app(CourierPoolService::class)->claim($driver, $id);

        $assigned = $this->getJson("/api/v1/courier/orders/$id")->assertOk()->json('data');
        $this->assertSame('driver_assigned', $assigned['stage']);
        $this->assertSame('Asha Rao', $assigned['driver']['name']);
        $this->assertSame('98450', $assigned['driver']['mobile']);
        $this->assertContains('driver_assigned', collect($assigned['timeline'])->pluck('key')->all());

        $stops = app(CourierStopService::class);
        [$pickup, $drop] = $claimed->stops;
        $stops->arrive($driver, $pickup->id);
        $stops->complete($driver, $pickup->id);
        $transit = $this->getJson("/api/v1/courier/orders/$id")->json('data');
        $this->assertSame('in_transit', $transit['stage']);
        $this->assertFalse($transit['can_cancel'], 'cannot cancel once a stop is done');
        $this->assertNotNull(collect($transit['stops'])->firstWhere('type', 'dropoff')['delivery_code']);

        $stops->arrive($driver, $drop->id);
        $stops->complete($driver, $drop->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);
        $delivered = $this->getJson("/api/v1/courier/orders/$id")->json('data');
        $this->assertSame('delivered', $delivered['stage']);
        $this->assertNull(collect($delivered['stops'])->firstWhere('type', 'dropoff')['delivery_code'], 'a used code is no longer shown');
        $this->assertContains('dropoff_done', collect($delivered['timeline'])->pluck('key')->all());
    }

    public function test_driver_card_carries_the_courier_rating_and_delivery_count(): void
    {
        $driver = $this->makeDriver(['name' => 'Asha Rao', 'mobile' => '98450']);

        // Two earlier rated jobs (4 and 5 stars), a skip that must not count, and one delivered job.
        foreach ([4, 5] as $stars) {
            \Modules\Courier\Models\CourierOrderRating::query()->create([
                'courier_order_id' => $this->place()->json('data.id'), 'user_id' => $this->me->id,
                'driver_id' => $driver->id, 'rating' => $stars, 'skipped' => false,
            ]);
        }
        \Modules\Courier\Models\CourierOrderRating::query()->create([
            'courier_order_id' => $this->place()->json('data.id'), 'user_id' => $this->me->id,
            'driver_id' => $driver->id, 'rating' => 1, 'skipped' => true,
        ]);
        $done = $this->place()->json('data.id');
        CourierOrder::query()->whereKey($done)->update(['claimed_by_driver_id' => $driver->id, 'status' => 'completed']);

        $id = $this->place()->json('data.id');
        app(CourierPoolService::class)->claim($driver, $id);

        $card = $this->getJson("/api/v1/courier/orders/$id")->assertOk()->json('data.driver');
        $this->assertEqualsWithDelta(4.5, $card['rating']['average'], 0.001);
        $this->assertSame(2, $card['rating']['count']);
        $this->assertSame(1, $card['deliveries']);
        $this->assertArrayHasKey('photo_url', $card);
    }

    public function test_a_driver_with_no_history_has_null_rating_and_zero_deliveries(): void
    {
        $driver = $this->makeDriver(['name' => 'New Rider']);
        $id = $this->place()->json('data.id');
        app(CourierPoolService::class)->claim($driver, $id);

        $card = $this->getJson("/api/v1/courier/orders/$id")->assertOk()->json('data.driver');
        $this->assertNull($card['rating']);
        $this->assertSame(0, $card['deliveries']);
    }

    public function test_an_order_can_be_looked_up_by_its_number_but_only_by_its_owner(): void
    {
        $id = $this->place()->json('data.id');
        $no = CourierOrder::find($id)->order_no;

        $this->getJson('/api/v1/courier/orders/lookup?order_no='.urlencode('  '.strtolower($no).' '))
            ->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.order_no', $no);

        $this->getJson('/api/v1/courier/orders/lookup?order_no=NOPE-0000')->assertNotFound()->assertJsonPath('error_code', 'order_not_found');
        $this->getJson('/api/v1/courier/orders/lookup')->assertStatus(422);

        Sanctum::actingAs($this->makeCustomer(0));
        $this->getJson('/api/v1/courier/orders/lookup?order_no='.urlencode($no))->assertNotFound();
    }

    public function test_list_cards_carry_the_first_item_and_the_driver_once_assigned(): void
    {
        $category = \Modules\Courier\Models\CourierParcelCategory::query()->create(['code' => 'gifts', 'surcharge' => 10, 'active' => true, 'sort_order' => 1]);
        \Modules\Courier\Models\CourierParcelCategoryTranslation::query()->create(['category_id' => $category->id, 'locale' => 'en', 'name' => 'Gifts', 'description' => 'x']);
        $payload = $this->body();
        $payload['parcels'][0]['category_id'] = $category->id;
        $id = $this->postJson('/api/v1/courier/orders', $payload)->json('data.id');

        $card = collect($this->getJson('/api/v1/courier/orders')->json('data.orders'))->firstWhere('id', $id);
        $this->assertSame('Gifts', $card['first_item']);
        $this->assertNull($card['driver']);
        $this->assertSame(0, $card['done_stops']);

        $driver = $this->makeDriver(['name' => 'Asha Rao']);
        $claimed = app(CourierPoolService::class)->claim($driver, $id);
        app(CourierStopService::class)->arrive($driver, $claimed->stops[0]->id);
        app(CourierStopService::class)->complete($driver, $claimed->stops[0]->id);
        $card = collect($this->getJson('/api/v1/courier/orders')->json('data.orders'))->firstWhere('id', $id);
        $this->assertSame('Asha Rao', $card['driver']['name']);
        $this->assertArrayHasKey('rating', $card['driver']);
        $this->assertArrayNotHasKey('mobile', $card['driver'], 'the list card stays light');
        $this->assertSame(1, $card['done_stops'], 'the pickup is done');
    }

    public function test_config_categories_carry_a_from_price(): void
    {
        $category = \Modules\Courier\Models\CourierParcelCategory::query()->create(['code' => 'gifts', 'surcharge' => 10, 'active' => true, 'sort_order' => 1]);

        $cats = collect($this->getJson('/api/v1/courier/config')->json('data.categories'));
        // seedPricing: base 50, min fare 60 → the cheapest delivery is 60, plus the category's surcharge.
        $this->assertEquals(70, $cats->firstWhere('id', $category->id)['from_price']);
    }

    public function test_cancelling_refunds_a_wallet_payment_and_closes_the_job(): void
    {
        $id = $this->place(['payment_method' => 'wallet'])->json('data.id');
        $this->assertLessThan(1000, $this->walletBalance($this->me->id));

        $res = $this->postJson("/api/v1/courier/orders/$id/cancel", ['reason' => 'changed_mind'])->assertOk();

        $this->assertSame('cancelled', $res->json('data.stage'));
        $this->assertEquals(1000, $this->walletBalance($this->me->id));
        $this->assertFalse($res->json('data.is_paid'));
        $this->assertSame('changed_mind', CourierOrder::find($id)->cancellation_reason_code);
        $this->postJson("/api/v1/courier/orders/$id/cancel")->assertStatus(409);
    }

    public function test_cancelling_after_pickup_is_refused_and_keeps_the_payment(): void
    {
        $id = $this->place(['payment_method' => 'wallet'])->json('data.id');
        $driver = $this->makeDriver();
        $claimed = app(CourierPoolService::class)->claim($driver, $id);
        app(CourierStopService::class)->arrive($driver, $claimed->stops[0]->id);
        app(CourierStopService::class)->complete($driver, $claimed->stops[0]->id);
        $balance = $this->walletBalance($this->me->id);

        $this->postJson("/api/v1/courier/orders/$id/cancel")
            ->assertStatus(409)->assertJsonPath('error_code', 'already_started');
        $this->assertEquals($balance, $this->walletBalance($this->me->id));
    }
}
