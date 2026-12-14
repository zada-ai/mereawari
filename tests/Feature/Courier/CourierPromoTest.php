<?php

namespace Tests\Feature\Courier;

use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Payment\DriverWallet;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPromoCode;
use Modules\Courier\Models\CourierPromoCodeUsage;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierQuoteService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

class CourierPromoTest extends CourierTestCase
{
    private const ZONE = '11111111-1111-1111-1111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $this->setting('courier-delivery-addon', '1');
        $this->setting('food_cod_outstanding_limit', '1000');
        \DB::table('zones')->insert(['id' => self::ZONE, 'name' => 'Central', 'active' => true]);
        $this->seedPricing(); // 20% platform commission
        $this->app->instance(CourierZoneResolver::class, new class extends CourierZoneResolver {
            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return '11111111-1111-1111-1111-111111111111';
            }
        });
    }

    private function promo(array $overrides = []): CourierPromoCode
    {
        return CourierPromoCode::query()->create($overrides + ['code' => 'SAVE20', 'type' => 'percent', 'value' => 20, 'active' => true]);
    }

    private function quote(?string $code, ?int $userId = 1, array $extra = []): array
    {
        return app(CourierQuoteService::class)->quote($this->jobPayload() + ['promo_code' => $code, 'user_id' => $userId] + $extra);
    }

    private function place(User $user, ?string $code, string $method = 'cash'): CourierOrder
    {
        return app(CourierOrderService::class)->create($this->jobPayload() + [
            'user_id' => $user->id, 'payment_method' => $method, 'promo_code' => $code,
        ]);
    }

    private function errorOf(callable $fn): string
    {
        try {
            $fn();
        } catch (CourierException $e) {
            return $e->errorCode;
        }
        $this->fail('expected a CourierException');
    }

    private function deliver(CourierOrder $order, $driver): CourierOrder
    {
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        foreach ($claimed->stops->where('type', 'pickup') as $p) {
            $stops->arrive($driver, $p->id);
            $stops->complete($driver, $p->id);
        }
        foreach ($claimed->stops->where('type', 'dropoff') as $d) {
            $stops->arrive($driver, $d->id);
            $stops->complete($driver, $d->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);
        }

        return CourierOrder::find($order->id);
    }

    // ---- the maths --------------------------------------------------------------------------

    public function test_a_percent_discount_comes_off_the_fare_before_tax_and_the_platform_funds_it(): void
    {
        $this->setting('courier_service_tax_percent', '10');
        $this->promo();
        $plain = $this->quote(null);
        $fare = $plain['total_price'] / 1.1; // the fare before tax

        $q = $this->quote('save20');

        $this->assertEqualsWithDelta($fare * 0.2, $q['discount'], 0.01);
        $this->assertEqualsWithDelta(($fare - $q['discount']) * 1.1, $q['total_price'], 0.01, 'tax is charged on the discounted fare');
        $this->assertEquals($plain['driver_amount'], $q['driver_amount'], 'the driver is still paid on the full fare');
        $this->assertEqualsWithDelta($plain['platform_amount'] - $q['discount'], $q['platform_amount'], 0.01);
        $this->assertEqualsWithDelta($fare - $q['discount'], $q['driver_amount'] + $q['platform_amount'], 0.01, 'driver + platform = the discounted fare');
        $this->assertSame('SAVE20', $q['promo_code']);
    }

    public function test_the_components_still_sum_to_the_total(): void
    {
        $this->setting('courier_service_tax_percent', '5');
        $this->promo(['type' => 'flat', 'value' => 12.5]);

        $q = $this->quote('SAVE20');

        $sum = $q['base_fare'] + $q['distance_fare'] + $q['extra_stop_fare'] + $q['size_fare'] + $q['surcharge'] - $q['discount'] + $q['service_tax'];
        $this->assertEqualsWithDelta($q['total_price'], $sum, 0.011);
        $this->assertEquals(12.5, $q['discount']);
    }

    public function test_the_discount_never_exceeds_the_fare_or_the_cap(): void
    {
        $plain = $this->quote(null)['total_price'];
        $this->promo(['type' => 'flat', 'value' => 9999]);
        $q = $this->quote('SAVE20');
        $this->assertEquals($plain, $q['discount']);
        $this->assertEquals(0.0, $q['total_price']);

        CourierPromoCode::query()->update(['type' => 'percent', 'value' => 50, 'max_discount' => 10]);
        $this->assertEquals(10.0, $this->quote('SAVE20')['discount']);
    }

    // ---- eligibility ------------------------------------------------------------------------

    public function test_every_way_a_code_can_be_refused_has_its_own_stable_code(): void
    {
        $this->assertSame('promo_invalid', $this->errorOf(fn () => $this->quote('NOPE')));

        $promo = $this->promo();
        $promo->update(['active' => false]);
        $this->assertSame('promo_invalid', $this->errorOf(fn () => $this->quote('SAVE20')));
        $promo->update(['active' => true, 'starts_at' => now()->addDay()]);
        $this->assertSame('promo_invalid', $this->errorOf(fn () => $this->quote('SAVE20')), 'not started yet');
        $promo->update(['starts_at' => null, 'ends_at' => now()->subMinute()]);
        $this->assertSame('promo_expired', $this->errorOf(fn () => $this->quote('SAVE20')));

        $promo->update(['ends_at' => null, 'min_fare' => 10000]);
        $this->assertSame('promo_min_not_met', $this->errorOf(fn () => $this->quote('SAVE20')));

        $promo->update(['min_fare' => 0, 'service_level' => 'express']);
        $this->assertSame('promo_not_eligible', $this->errorOf(fn () => $this->quote('SAVE20')));

        \DB::table('zones')->insert(['id' => '22222222-2222-2222-2222-222222222222', 'name' => 'Other', 'active' => true]);
        $promo->update(['service_level' => null, 'zone_id' => '22222222-2222-2222-2222-222222222222']);
        $this->assertSame('promo_not_eligible', $this->errorOf(fn () => $this->quote('SAVE20', 1, ['zone_id' => self::ZONE])));

        $promo->update(['zone_id' => null]);
        $this->assertSame('promo_not_eligible', $this->errorOf(fn () => $this->quote('SAVE20', null)), 'needs an account');
    }

    public function test_codes_are_matched_ignoring_case_and_spaces(): void
    {
        $this->promo();

        $this->assertSame('SAVE20', $this->quote('  save20 ')['promo_code']);
    }

    public function test_first_order_only_codes_refuse_returning_customers(): void
    {
        $this->promo(['first_order_only' => true, 'per_user_limit' => null]);
        $new = $this->makeCustomer(1000);
        $this->place($new, 'SAVE20');

        $this->assertSame('promo_not_eligible', $this->errorOf(fn () => $this->place($new, 'SAVE20')));
        $this->assertNotNull($this->quote('SAVE20', $this->makeCustomer()->id)['promo_code']);
    }

    // ---- limits & races ---------------------------------------------------------------------

    public function test_per_customer_and_total_limits_are_enforced_when_the_order_is_placed(): void
    {
        $this->promo(['per_user_limit' => 1, 'total_uses_limit' => 2]);
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $c = $this->makeCustomer();

        $this->place($a, 'SAVE20');
        $this->assertSame('promo_used_up', $this->errorOf(fn () => $this->place($a, 'SAVE20')), 'one use each');
        $this->place($b, 'SAVE20');
        $this->assertSame('promo_used_up', $this->errorOf(fn () => $this->place($c, 'SAVE20')), 'two uses in all');

        $this->assertSame(2, CourierPromoCodeUsage::query()->count());
        $this->assertSame(2, CourierOrder::query()->count(), 'a refused order leaves nothing behind');
    }

    public function test_a_limit_hit_between_the_quote_and_the_placing_rolls_the_order_back_with_the_wallet(): void
    {
        $promo = $this->promo(['total_uses_limit' => 1]);
        $customer = $this->makeCustomer(1000);
        // Someone else takes the last use after this customer saw the discount.
        $quote = $this->quote('SAVE20', $customer->id);
        $this->assertGreaterThan(0, $quote['discount']);
        $other = $this->createJob(); // some other customer's order, which has just used the last redemption
        CourierPromoCodeUsage::query()->create(['promo_code_id' => $promo->id, 'user_id' => 999, 'courier_order_id' => $other->id, 'discount_applied' => 5]);

        $this->assertSame('promo_used_up', $this->errorOf(fn () => $this->place($customer, 'SAVE20', 'wallet')));
        $this->assertEqualsWithDelta(1000, $this->walletBalance($customer->id), 0.001);
        $this->assertSame(1, CourierOrder::query()->count(), 'only the other order exists');
    }

    // ---- money ------------------------------------------------------------------------------

    public function test_a_wallet_job_charges_the_discounted_total_and_still_pays_the_driver_in_full(): void
    {
        $this->promo();
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();

        $order = $this->place($customer, 'SAVE20', 'wallet');

        $this->assertEqualsWithDelta(1000 - (float) $order->total_price, $this->walletBalance($customer->id), 0.001);
        $this->assertGreaterThan(0, (float) $order->discount);
        $this->assertSame('SAVE20', $order->promo_code);

        $done = $this->deliver($order, $driver);
        $this->assertEqualsWithDelta((float) $done->driver_amount, (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance'), 0.001);
    }

    public function test_a_cash_job_with_a_big_discount_tops_the_driver_up_so_they_lose_nothing(): void
    {
        $this->promo(['type' => 'flat', 'value' => 40]); // the driver's share is more than the customer now pays
        $customer = $this->makeCustomer();
        $driver = $this->makeDriver();
        $order = $this->place($customer, 'SAVE20', 'cash');
        $this->assertLessThan((float) $order->driver_amount, (float) $order->total_price);

        $done = $this->deliver($order, $driver);

        $shortfall = round((float) $done->driver_amount - (float) $done->total_price, 2);
        $this->assertEqualsWithDelta($shortfall, (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance'), 0.001, 'the platform pays the gap');
        $this->assertEqualsWithDelta(0, (float) DriverCodBalance::query()->where('driver_id', $driver->id)->value('outstanding_amount'), 0.001, 'and the driver owes nothing');
    }

    public function test_a_cash_job_with_a_small_discount_needs_no_top_up_and_remits_the_platforms_reduced_share(): void
    {
        $this->promo(['type' => 'flat', 'value' => 5]);
        $customer = $this->makeCustomer();
        $driver = $this->makeDriver();
        $order = $this->place($customer, 'SAVE20', 'cash');

        $done = $this->deliver($order, $driver);

        $this->assertSame(0.0, (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance'));
        $this->assertEqualsWithDelta((float) $done->total_price - (float) $done->driver_amount, (float) DriverCodBalance::query()->where('driver_id', $driver->id)->value('outstanding_amount'), 0.001);
    }

    // ---- giving the code back ---------------------------------------------------------------

    public function test_a_cancellation_that_refunds_in_full_gives_the_code_back(): void
    {
        $this->promo(['per_user_limit' => 1]);
        $customer = $this->makeCustomer(1000);
        $order = $this->place($customer, 'SAVE20', 'wallet');

        app(CourierOrderService::class)->cancel($order, null, 'customer');

        $this->assertNotNull(CourierPromoCodeUsage::query()->first()->released_at);
        $this->place($customer, 'SAVE20', 'wallet'); // usable again
        $this->assertSame(2, CourierPromoCodeUsage::query()->count());
    }

    public function test_a_cancellation_fee_keeps_the_code_used(): void
    {
        $this->setting('courier_cancel_fee_enabled', '1');
        $this->setting('courier_cancel_fee_percent', '20');
        $this->setting('courier_cancel_free_minutes', '2');
        $this->promo(['per_user_limit' => 1]);
        $customer = $this->makeCustomer(1000);
        $order = $this->place($customer, 'SAVE20', 'wallet');
        app(CourierPoolService::class)->claim($this->makeDriver(), $order->id);
        CourierOrder::whereKey($order->id)->update(['claimed_at' => now()->subMinutes(10)]);

        $done = app(CourierOrderService::class)->cancel(CourierOrder::find($order->id), null, 'customer');

        $this->assertGreaterThan(0, (float) $done->cancellation_fee);
        $this->assertNull(CourierPromoCodeUsage::query()->first()->released_at);
        $this->assertSame('promo_used_up', $this->errorOf(fn () => $this->place($customer, 'SAVE20', 'wallet')));
    }

    public function test_an_expired_job_and_a_failed_job_give_the_code_back(): void
    {
        $this->promo(['per_user_limit' => 1]);
        $a = $this->makeCustomer(1000);
        $expiring = $this->place($a, 'SAVE20', 'wallet');
        CourierOrder::whereKey($expiring->id)->update(['status' => 'pooled', 'pool_expires_at' => now()->subMinute()]);

        app(CourierPoolService::class)->expireStale();
        $this->assertNotNull(CourierPromoCodeUsage::query()->where('courier_order_id', $expiring->id)->value('released_at'));

        $failing = $this->place($a, 'SAVE20', 'wallet');
        $driver = $this->makeDriver();
        $claimed = app(CourierPoolService::class)->claim($driver, $failing->id);
        app(CourierStopService::class)->fail($driver, $claimed->stops[0]->id, 'sender_unavailable');
        $this->assertNotNull(CourierPromoCodeUsage::query()->where('courier_order_id', $failing->id)->value('released_at'));
    }

    public function test_a_delivered_job_keeps_its_redemption(): void
    {
        $this->promo(['per_user_limit' => 1]);
        $customer = $this->makeCustomer(1000);
        $this->deliver($this->place($customer, 'SAVE20', 'wallet'), $this->makeDriver());

        $this->assertNull(CourierPromoCodeUsage::query()->first()->released_at);
    }

    public function test_marketplace_funded_jobs_cannot_carry_a_promo(): void
    {
        $this->promo();

        $this->assertSame('promo_not_eligible', $this->errorOf(fn () => app(CourierOrderService::class)->create(
            $this->jobPayload() + ['payment_method' => 'platform_funded', 'promo_code' => 'SAVE20']
        )));
    }

    // ---- API --------------------------------------------------------------------------------

    public function test_the_api_quotes_places_and_describes_a_discounted_order(): void
    {
        $this->promo();
        $me = $this->makeCustomer(1000);
        Sanctum::actingAs($me);

        $plain = $this->postJson('/api/v1/courier/quote', $this->jobPayload())->assertOk()->json('data.quote');
        $this->assertEquals(0, $plain['discount']);
        $this->assertNull($plain['promo_code']);

        $q = $this->postJson('/api/v1/courier/quote', $this->jobPayload() + ['promo_code' => 'save20'])->assertOk()->json('data.quote');
        $this->assertGreaterThan(0, $q['discount']);
        $this->assertLessThan($plain['total_price'], $q['total_price']);
        $this->assertSame('SAVE20', $q['promo_code']);

        $placed = $this->postJson('/api/v1/courier/orders', $this->jobPayload() + ['promo_code' => 'SAVE20', 'payment_method' => 'wallet', 'client_token' => 'p1'])->assertOk();
        $this->assertEquals($q['total_price'], $placed->json('data.pricing.total_price'));
        $this->assertEquals($q['discount'], $placed->json('data.pricing.discount'));
        $this->assertSame('SAVE20', $placed->json('data.pricing.promo_code'));

        // A retry with the same token is the same order and uses the code once.
        $this->postJson('/api/v1/courier/orders', $this->jobPayload() + ['promo_code' => 'SAVE20', 'payment_method' => 'wallet', 'client_token' => 'p1'])->assertOk();
        $this->assertSame(1, CourierPromoCodeUsage::query()->count());
    }

    public function test_the_api_says_why_a_code_was_refused(): void
    {
        $this->promo(['ends_at' => now()->subDay()]);
        Sanctum::actingAs($this->makeCustomer(1000));

        $this->postJson('/api/v1/courier/quote', $this->jobPayload() + ['promo_code' => 'SAVE20'])
            ->assertStatus(422)->assertJsonPath('error_code', 'promo_expired');
        $this->postJson('/api/v1/courier/quote', $this->jobPayload() + ['promo_code' => 'WHAT'])
            ->assertStatus(422)->assertJsonPath('error_code', 'promo_invalid');
        $this->postJson('/api/v1/courier/orders', $this->jobPayload() + ['promo_code' => 'SAVE20', 'payment_method' => 'cash', 'client_token' => 'p2'])
            ->assertStatus(422)->assertJsonPath('error_code', 'promo_expired');
        $this->assertSame(0, CourierOrder::query()->count());
    }

    // ---- admin ------------------------------------------------------------------------------

    public function test_admin_creates_edits_and_switches_off_a_code(): void
    {
        $this->withoutMiddleware();
        $this->withoutMiddleware(\App\Http\Middleware\HandleInertiaRequests::class);

        $res = $this->postJson('/courier/admin/promos', [
            'code' => ' welcome-20 ', 'type' => 'percent', 'value' => 20, 'max_discount' => 50, 'per_user_limit' => 1,
            'first_order_only' => true, 'starts_at' => '2026-11-01T00:00', 'ends_at' => '2026-12-01T00:00',
        ])->assertOk();

        $id = $res->json('promo.id');
        $promo = CourierPromoCode::query()->findOrFail($id);
        $this->assertSame('WELCOME-20', $promo->code, 'stored upper-case and trimmed');
        $this->assertTrue($promo->first_order_only);
        $this->assertEquals(50, $promo->max_discount);
        $this->assertTrue($promo->active);

        $this->postJson("/courier/admin/promos/$id", ['code' => 'WELCOME-20', 'type' => 'flat', 'value' => 15, 'active' => false, 'max_discount' => null])->assertOk();
        $promo->refresh();
        $this->assertSame('flat', $promo->type);
        $this->assertFalse($promo->active);
        $this->assertNull($promo->max_discount, 'a cleared field is cleared');
    }

    public function test_admin_input_is_validated(): void
    {
        $this->withoutMiddleware();
        $this->promo(['code' => 'TAKEN']);

        $this->postJson('/courier/admin/promos', ['code' => 'taken', 'type' => 'flat', 'value' => 5])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/courier/admin/promos', ['code' => 'BAD CODE', 'type' => 'flat', 'value' => 5])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/courier/admin/promos', ['code' => 'BIG', 'type' => 'percent', 'value' => 150])->assertStatus(422)->assertJsonValidationErrors('value');
        $this->postJson('/courier/admin/promos', ['code' => 'ZERO', 'type' => 'flat', 'value' => 0])->assertStatus(422)->assertJsonValidationErrors('value');
        $this->postJson('/courier/admin/promos', ['code' => 'BACK', 'type' => 'flat', 'value' => 5, 'starts_at' => '2026-12-01', 'ends_at' => '2026-11-01'])
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');
    }

    public function test_a_used_code_cannot_be_deleted_but_an_unused_one_can(): void
    {
        $this->withoutMiddleware();
        $used = $this->promo(['code' => 'USED']);
        $this->place($this->makeCustomer(), 'USED');
        $fresh = $this->promo(['code' => 'FRESH']);

        $this->deleteJson("/courier/admin/promos/{$used->id}")->assertStatus(422);
        $this->assertNotNull(CourierPromoCode::query()->find($used->id));

        $this->deleteJson("/courier/admin/promos/{$fresh->id}")->assertOk();
        $this->assertNull(CourierPromoCode::query()->find($fresh->id));
    }

    public function test_the_admin_list_counts_real_uses_and_what_was_given_away(): void
    {
        $this->withoutMiddleware();
        $this->withoutMiddleware(\App\Http\Middleware\HandleInertiaRequests::class);
        $this->promo();
        $kept = $this->place($this->makeCustomer(), 'SAVE20');
        $released = $this->place($this->makeCustomer(1000), 'SAVE20', 'wallet');
        app(CourierOrderService::class)->cancel($released, null, 'customer');

        $row = $this->get('/courier/admin/promos', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('props.promos.0');

        $this->assertSame(1, $row['used'], 'a released redemption no longer counts');
        $this->assertEqualsWithDelta((float) $kept->discount, $row['discounted'], 0.001);
    }

    public function test_the_admin_order_page_shows_the_promo(): void
    {
        $this->withoutMiddleware();
        $this->withoutMiddleware(\App\Http\Middleware\HandleInertiaRequests::class);
        $this->promo();
        $order = $this->place($this->makeCustomer(), 'SAVE20');

        $pricing = $this->get("/courier/admin/orders/view/{$order->id}", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('props.order.pricing');

        $this->assertSame('SAVE20', $pricing['promo_code']);
        $this->assertEquals((float) $order->discount, $pricing['discount']);
    }
}
