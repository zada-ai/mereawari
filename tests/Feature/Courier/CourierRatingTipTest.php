<?php

namespace Tests\Feature\Courier;

use App\Models\Payment\DriverWallet;
use App\Models\Payment\UserWalletHistory;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierOrderRating;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

class CourierRatingTipTest extends CourierTestCase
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
        $this->seedPricing();
        $this->app->instance(CourierZoneResolver::class, new class extends CourierZoneResolver {
            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return '11111111-1111-1111-1111-111111111111';
            }
        });
        Schema::table('users', function ($t) {
            $t->decimal('rating', 4, 2)->default(0);
            $t->decimal('rating_total', 10, 2)->default(0);
            $t->integer('no_of_ratings')->default(0);
            $t->timestamp('created_at')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
    }

    /** A driver whose user record carries the running rating, like the real app. */
    private function driverWithUser(): array
    {
        $userId = \DB::table('users')->insertGetId(['name' => 'Asha', 'mobile' => '9845000000']);

        return [$this->makeDriver(['user_id' => $userId]), $userId];
    }

    private function driverWallet($driver): float
    {
        return (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
    }

    private function place(User $customer, string $method = 'cash', float $tip = 0): CourierOrder
    {
        return app(CourierOrderService::class)->create($this->jobPayload() + [
            'user_id' => $customer->id, 'payment_method' => $method, 'tip_amount' => $tip,
        ]);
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

    // ---- checkout tip -----------------------------------------------------------------------

    public function test_a_checkout_tip_is_charged_with_the_fare_and_paid_to_the_driver_on_delivery(): void
    {
        $customer = $this->makeCustomer(1000);
        [$driver] = $this->driverWithUser();

        $order = $this->place($customer, 'wallet', 20);
        $total = (float) $order->total_price;

        $this->assertSame('held', $order->tip_status);
        $this->assertEqualsWithDelta(1000 - $total - 20, $this->walletBalance($customer->id), 0.001);
        $this->assertSame(0.0, $this->driverWallet($driver), 'a held tip is not the driver\'s yet');

        $done = $this->deliver($order, $driver);

        $this->assertSame('paid', $done->tip_status);
        $this->assertEqualsWithDelta((float) $done->driver_amount + 20, $this->driverWallet($driver), 0.001, 'fare share plus the whole tip');
        $this->assertSame(
            ['courier_order_payment', 'courier_tip_payment'],
            UserWalletHistory::query()->where('user_id', $customer->id)->orderBy('created_at')->orderBy('remarks', 'desc')->pluck('remarks')->sort()->values()->all()
        );
    }

    public function test_a_held_tip_goes_back_when_the_job_is_cancelled_even_with_a_cancellation_fee_kept(): void
    {
        $customer = $this->makeCustomer(1000);
        $order = $this->place($customer, 'wallet', 30);

        app(CourierOrderService::class)->cancel($order);

        $fresh = CourierOrder::find($order->id);
        $this->assertSame('refunded', $fresh->tip_status);
        $this->assertEqualsWithDelta(1000, $this->walletBalance($customer->id), 0.001, 'fare and tip both returned');
        $this->assertTrue(UserWalletHistory::query()->where('remarks', 'courier_tip_refund')->where('amount', 30)->exists());
    }

    public function test_a_held_tip_goes_back_when_the_job_fails(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $order = $this->place($customer, 'wallet', 30);
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);

        app(CourierStopService::class)->fail($driver, $claimed->stops[0]->id, 'sender_unavailable');

        $this->assertEqualsWithDelta(1000, $this->walletBalance($customer->id), 0.001);
        $this->assertSame('refunded', CourierOrder::find($order->id)->tip_status);
        $this->assertSame(0.0, $this->driverWallet($driver));
    }

    public function test_checkout_tips_are_wallet_only_and_capped(): void
    {
        $customer = $this->makeCustomer(1000);

        foreach ([['cash', 10, 'tip_wallet_only'], ['wallet', 5000, 'invalid_tip']] as [$method, $tip, $code]) {
            try {
                $this->place($customer, $method, $tip);
                $this->fail("$method tip of $tip should have been refused");
            } catch (\Modules\Courier\Exceptions\CourierException $e) {
                $this->assertSame($code, $e->errorCode);
            }
        }
        $this->assertSame(0, CourierOrder::query()->count());

        $this->setting('courier_tips_enabled', '0');
        try {
            $this->place($customer, 'wallet', 10);
            $this->fail('tips are switched off');
        } catch (\Modules\Courier\Exceptions\CourierException $e) {
            $this->assertSame('tips_disabled', $e->errorCode);
        }
    }

    public function test_a_tip_the_wallet_cannot_cover_rolls_the_whole_order_back(): void
    {
        $customer = $this->makeCustomer(60); // enough for the fare, not for fare + tip

        try {
            $this->place($customer, 'wallet', 40);
            $this->fail('expected insufficient_wallet');
        } catch (\Modules\Courier\Exceptions\CourierException $e) {
            $this->assertSame('insufficient_wallet', $e->errorCode);
        }
        $this->assertSame(0, CourierOrder::query()->count());
        $this->assertEqualsWithDelta(60, $this->walletBalance($customer->id), 0.001);
    }

    // ---- API: tip after delivery, rating ----------------------------------------------------

    private function deliveredFor(User $customer, string $method = 'cash'): array
    {
        [$driver, $driverUserId] = $this->driverWithUser();
        $order = $this->deliver($this->place($customer, $method), $driver);

        return [$order, $driver, $driverUserId];
    }

    public function test_config_offers_tip_presets_and_rating_tags(): void
    {
        Sanctum::actingAs($this->makeCustomer());

        $data = $this->getJson('/api/v1/courier/config')->assertOk()->json('data');

        $this->assertTrue($data['tips']['enabled']);
        $this->assertEquals([10, 20, 50], $data['tips']['presets']);
        $this->assertContains('on_time', $data['rating_tags']['positive']);
        $this->assertContains('late', $data['rating_tags']['negative']);
    }

    public function test_a_delivered_cash_job_can_be_tipped_once_from_the_wallet(): void
    {
        $customer = $this->makeCustomer(500);
        [$order, $driver] = $this->deliveredFor($customer, 'cash');
        Sanctum::actingAs($customer);

        $detail = $this->getJson("/api/v1/courier/orders/{$order->id}")->assertOk()->json('data');
        $this->assertTrue($detail['tip']['can_tip']);

        $res = $this->postJson("/api/v1/courier/orders/{$order->id}/tip", ['amount' => 25])->assertOk();
        $this->assertEquals(25, $res->json('data.tip.amount'));
        $this->assertSame('paid', $res->json('data.tip.status'));
        $this->assertFalse($res->json('data.tip.can_tip'));
        $this->assertEqualsWithDelta(475, $this->walletBalance($customer->id), 0.001);
        $this->assertEqualsWithDelta(25, $this->driverWallet($driver), 0.001);

        $this->postJson("/api/v1/courier/orders/{$order->id}/tip", ['amount' => 25])
            ->assertStatus(422)->assertJsonPath('error_code', 'tip_not_allowed');
        $this->assertEqualsWithDelta(475, $this->walletBalance($customer->id), 0.001, 'no second charge');
    }

    public function test_tipping_needs_a_delivered_job_of_your_own_and_enough_wallet(): void
    {
        $customer = $this->makeCustomer(5);
        $open = $this->place($customer, 'cash');
        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/courier/orders/{$open->id}/tip", ['amount' => 10])
            ->assertStatus(422)->assertJsonPath('error_code', 'tip_not_allowed');

        [$done] = $this->deliveredFor($customer);
        $this->postJson("/api/v1/courier/orders/{$done->id}/tip", ['amount' => 10])
            ->assertStatus(422)->assertJsonPath('error_code', 'insufficient_wallet');

        Sanctum::actingAs($this->makeCustomer(500));
        $this->postJson("/api/v1/courier/orders/{$done->id}/tip", ['amount' => 10])->assertNotFound();
    }

    public function test_rating_updates_the_drivers_average_once(): void
    {
        $customer = $this->makeCustomer();
        [$order, $driver, $driverUserId] = $this->deliveredFor($customer);
        Sanctum::actingAs($customer);

        $this->assertTrue($this->getJson("/api/v1/courier/orders/{$order->id}")->json('data.can_rate'));

        $res = $this->postJson("/api/v1/courier/orders/{$order->id}/rating", [
            'rating' => 4, 'comment' => ' Quick and polite ', 'tags' => ['polite', 'on_time', 'made_up'],
        ])->assertOk();

        $this->assertFalse($res->json('data.can_rate'));
        $this->assertSame(4, $res->json('data.rating.stars'));
        $this->assertSame('Quick and polite', $res->json('data.rating.comment'));
        $this->assertSame(['polite', 'on_time'], $res->json('data.rating.tags'), 'unknown tags are dropped');
        $user = User::query()->find($driverUserId);
        $this->assertEquals(4, $user->rating);
        $this->assertSame(1, (int) $user->no_of_ratings);
        $this->assertTrue(CourierOrder::find($order->id)->user_rated);

        $this->postJson("/api/v1/courier/orders/{$order->id}/rating", ['rating' => 1])
            ->assertStatus(422)->assertJsonPath('error_code', 'rating_not_allowed');
        $this->assertEquals(4, User::query()->find($driverUserId)->rating, 'a second rating changes nothing');

        // A second job rated 2 averages to 3.
        $second = $this->deliver($this->place($customer), $driver);
        $this->postJson("/api/v1/courier/orders/{$second->id}/rating", ['rating' => 2])->assertOk();
        $this->assertEquals(3, User::query()->find($driverUserId)->rating);
        $this->assertSame(2, (int) User::query()->find($driverUserId)->no_of_ratings);
    }

    public function test_rating_is_validated_and_only_for_your_own_delivered_job(): void
    {
        $customer = $this->makeCustomer();
        $open = $this->place($customer);
        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/courier/orders/{$open->id}/rating", ['rating' => 5])
            ->assertStatus(422)->assertJsonPath('error_code', 'rating_not_allowed');

        [$done] = $this->deliveredFor($customer);
        $this->postJson("/api/v1/courier/orders/{$done->id}/rating", ['rating' => 6])->assertStatus(422)->assertJsonValidationErrors('rating');
        $this->postJson("/api/v1/courier/orders/{$done->id}/rating", [])->assertStatus(422);

        Sanctum::actingAs($this->makeCustomer());
        $this->postJson("/api/v1/courier/orders/{$done->id}/rating", ['rating' => 5])->assertNotFound();
        $this->assertSame(0, CourierOrderRating::query()->count());
    }

    public function test_skipping_stops_the_prompt_without_touching_the_average(): void
    {
        $customer = $this->makeCustomer();
        [$order, , $driverUserId] = $this->deliveredFor($customer);
        Sanctum::actingAs($customer);

        $res = $this->postJson("/api/v1/courier/orders/{$order->id}/rating/skip")->assertOk();

        $this->assertFalse($res->json('data.can_rate'));
        $this->assertNull($res->json('data.rating'));
        $this->assertSame(0, (int) User::query()->find($driverUserId)->no_of_ratings);
        $this->assertTrue(CourierOrderRating::query()->first()->skipped);
    }

    public function test_the_driver_sees_the_tip_that_reached_them_and_the_rating_in_their_history(): void
    {
        $customer = $this->makeCustomer(500);
        [$driver] = $this->driverWithUser();
        $order = $this->deliver($this->place($customer, 'wallet', 20), $driver);
        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/courier/orders/{$order->id}/rating", ['rating' => 5, 'comment' => 'Great'])->assertOk();

        $row = \Modules\Courier\Support\CourierJobPresenter::historyRow(CourierOrder::find($order->id));

        $this->assertSame(20.0, $row['tip']);
        $this->assertSame(5, $row['rating']['stars']);
        $this->assertSame('Great', $row['rating']['comment']);

        // A held tip is not shown as earned.
        $held = $this->place($customer, 'wallet', 15);
        $this->assertSame(0.0, \Modules\Courier\Support\CourierJobPresenter::historyRow($held)['tip']);
    }

    public function test_the_admin_ratings_page_lists_feedback_filters_by_stars_and_averages_drivers(): void
    {
        $this->withoutMiddleware();
        $customer = $this->makeCustomer(500);
        [$driver] = $this->driverWithUser();
        foreach ([5, 2] as $stars) {
            $order = $this->deliver($this->place($customer), $driver);
            Sanctum::actingAs($customer);
            $this->postJson("/api/v1/courier/orders/{$order->id}/rating", ['rating' => $stars, 'comment' => "c$stars"])->assertOk();
        }
        $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

        $all = $this->get('/courier/admin/ratings', $inertia)->assertOk()->json('props');
        $this->assertSame(2, $all['ratings']['total']);
        $this->assertEquals(3.5, $all['drivers'][0]['average']);
        $this->assertSame(2, $all['drivers'][0]['total']);

        $low = $this->get('/courier/admin/ratings?stars=2', $inertia)->assertOk()->json('props');
        $this->assertSame(['c2'], array_column($low['ratings']['data'], 'comment'));
    }

    public function test_the_admin_order_page_shows_the_tip_and_the_rating(): void
    {
        $this->withoutMiddleware();
        $customer = $this->makeCustomer(500);
        [$driver] = $this->driverWithUser();
        $order = $this->deliver($this->place($customer, 'wallet', 20), $driver);
        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/courier/orders/{$order->id}/rating", ['rating' => 4])->assertOk();

        $props = $this->get("/courier/admin/orders/view/{$order->id}", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('props');
        $page = $props['order'] ?? $props;

        $this->assertEquals(20, $page['tip']['amount']);
        $this->assertSame('paid', $page['tip']['status']);
        $this->assertSame(4, $page['rating']['stars']);
    }
}
