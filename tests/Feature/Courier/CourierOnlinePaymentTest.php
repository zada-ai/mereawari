<?php

namespace Tests\Feature\Courier;

use App\Helpers\Rides\StorePaymentDetailForRideHelper;
use App\Jobs\Notifications\SendPushNotification;
use App\Models\Payment\DriverWallet;
use App\Models\Payment\PaymentRequest;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use App\Services\PaymentGatewayListService;
use App\Services\Payments\PaymentVerificationException;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPromoCode;
use Modules\Courier\Models\CourierPromoCodeUsage;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPaymentValidator;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierZoneResolver;

class CourierOnlinePaymentTest extends CourierTestCase
{
    use MakesReturnJobs;

    private const ZONE = '11111111-1111-1111-1111-111111111111';

    /** @var list<array<string, mixed>> */
    public array $gateways = [['gateway' => 'razorpay', 'enabled' => true, 'image' => 'x.png', 'url' => 'https://pay.test/razorpay']];

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([SendPushNotification::class]);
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
        $test = $this;
        $this->app->instance(PaymentGatewayListService::class, new class($test) extends PaymentGatewayListService {
            public function __construct(private $test) {}

            public function listForApi(bool $includeSavedCards = true): array
            {
                return $this->test->gateways;
            }
        });

        Schema::create('payments', function ($t) {
            $t->string('id')->primary();
            $t->unsignedInteger('user_id')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('payment_for')->nullable();
            $t->string('status')->nullable();
            $t->string('request_id')->nullable();
            $t->string('food_order_id')->nullable();
            $t->string('courier_order_id')->nullable();
            $t->string('grocery_order_id')->nullable();
            $t->string('pharmacy_order_id')->nullable();
            $t->string('ecommerce_order_id')->nullable();
            $t->string('currency')->nullable();
            $t->boolean('is_paid')->default(false);
            $t->string('plan_id')->nullable();
            $t->string('pawapay_deposit_id')->nullable();
            $t->string('gateway')->nullable();
            $t->string('gateway_order_id')->nullable();
            $t->string('gateway_reference')->nullable();
            $t->decimal('amount_paid', 12, 2)->nullable();
            $t->string('currency_paid')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });
        Schema::table('users', function ($t) {
            $t->string('lang')->nullable();
            $t->string('country')->nullable();
            $t->decimal('rating', 4, 2)->default(0);
            $t->decimal('rating_total', 10, 2)->default(0);
            $t->integer('no_of_ratings')->default(0);
            $t->timestamp('created_at')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
        Schema::create('countries', function ($t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->string('currency_code')->nullable();
            $t->string('currency_symbol')->nullable();
        });
    }

    /** A customer who can be pushed to. */
    private function customer(float $wallet = 0)
    {
        $user = $this->makeCustomer($wallet, 'Cara Lee');
        \DB::table('users')->where('id', $user->id)->update(['fcm_token' => 'tok'.$user->id]);

        return $user->fresh();
    }

    private function online($user, array $extra = []): CourierOrder
    {
        return app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $user->id, 'payment_method' => 'online'] + $extra);
    }

    /** The shared gateway code: validates a payment request, then settles a provider-confirmed payment. */
    private function gatewayFlow(): object
    {
        return new class {
            use StorePaymentDetailForRideHelper;

            public function start(array $request)
            {
                return $this->validatePay($request);
            }

            public function confirm(string $paymentId, VerifiedPayment $verified)
            {
                return $this->settleVerifiedPayment($paymentId, $verified, null);
            }

            protected function throwCustomException($message)
            {
                throw new \RuntimeException($message);
            }
        };
    }

    private function pay(CourierOrder $order, ?float $amount = null): PaymentRequest
    {
        $flow = $this->gatewayFlow();
        $payment = $flow->start(['user_id' => $order->user_id, 'courier_order_id' => $order->id, 'amount' => (float) $order->total_price, 'payment_for' => 'courier']);

        return $flow->confirm($payment->id, new VerifiedPayment('razorpay', 'pay_'.uniqid(), $amount ?? (float) $order->total_price, 'PHP'));
    }

    private function events(): array
    {
        return Bus::dispatched(SendPushNotification::class)->map(function ($job) {
            return (function () { return $this->data['event'] ?? null; })->call($job);
        })->all();
    }

    // ---- offering it ------------------------------------------------------------------------

    public function test_online_is_offered_only_when_a_gateway_is_on_and_the_admin_allows_it(): void
    {
        Sanctum::actingAs($this->customer());
        $this->assertContains('online', $this->getJson('/api/v1/courier/config')->json('data.payment_methods'));

        $this->gateways = [['gateway' => 'razorpay', 'enabled' => false, 'image' => 'x', 'url' => 'https://pay.test/r']];
        $this->assertNotContains('online', $this->getJson('/api/v1/courier/config')->json('data.payment_methods'), 'no gateway switched on');

        $this->gateways = [['gateway' => 'razorpay', 'enabled' => true, 'image' => 'x', 'url' => '']];
        $this->assertNotContains('online', $this->getJson('/api/v1/courier/config')->json('data.payment_methods'), 'a gateway with no payment page is no use');

        $this->gateways = [['gateway' => 'razorpay', 'enabled' => true, 'image' => 'x', 'url' => 'https://pay.test/r']];
        $this->setting('courier_online_payment_enabled', '0');
        $this->assertNotContains('online', $this->getJson('/api/v1/courier/config')->json('data.payment_methods'), 'switched off by the admin');
    }

    public function test_the_app_lists_only_the_gateways_that_are_on(): void
    {
        Sanctum::actingAs($this->customer());
        $this->gateways = [
            ['gateway' => 'razorpay', 'enabled' => true, 'image' => 'r.png', 'url' => 'https://pay.test/razorpay'],
            ['gateway' => 'stripe', 'enabled' => false, 'image' => 's.png', 'url' => 'https://pay.test/stripe'],
        ];

        $list = $this->getJson('/api/v1/courier/payment-gateways')->assertOk()->json('data');

        $this->assertSame(['razorpay'], array_column($list, 'gateway'));
        $this->assertSame('https://pay.test/razorpay', $list[0]['url']);
    }

    // ---- placing it -------------------------------------------------------------------------

    public function test_an_online_job_waits_unpaid_and_is_not_offered_to_drivers_or_announced(): void
    {
        $user = $this->customer(100);
        CourierPromoCode::query()->create(['code' => 'SAVE20', 'type' => 'percent', 'value' => 20, 'active' => true]);

        $order = $this->online($user, ['promo_code' => 'SAVE20']);

        $this->assertSame('pending_payment', $order->status);
        $this->assertFalse((bool) $order->is_paid);
        $this->assertSame('online', $order->payment_method);
        $this->assertEquals(100, $this->walletBalance($user->id), 'the wallet is not touched');
        $this->assertCount(0, app(CourierPoolService::class)->poolFor($this->makeDriver(), 12.9, 77.6), 'not offered to drivers yet');
        $this->assertNotContains('placed', $this->events(), 'not "booked" until paid');
        $this->assertSame(1, CourierPromoCodeUsage::query()->count(), 'the promo is held for it');
        $this->assertGreaterThan(0, (float) $order->discount);
    }

    public function test_the_customer_sees_what_is_due_and_there_is_nothing_to_track_yet(): void
    {
        $user = $this->customer();
        Sanctum::actingAs($user);
        $order = $this->online($user);

        $data = $this->getJson("/api/v1/courier/orders/{$order->id}")->assertOk()->json('data');

        $this->assertSame('awaiting_payment', $data['stage']);
        $this->assertTrue($data['is_active']);
        $this->assertTrue($data['payment']['awaiting']);
        $this->assertEquals($order->total_price, $data['payment']['amount_due']);
        $this->assertNull($data['tracking_url']);
        $this->assertTrue($data['can_cancel']);
        $this->getJson("/track/{$order->tracking_token}/data")->assertStatus(404);
        $active = collect($this->getJson('/api/v1/courier/orders?filter=active')->json('data.orders'))->pluck('id');
        $this->assertContains($order->id, $active->all(), 'still listed under the customer\'s parcels so they can pay or cancel');
    }

    public function test_the_api_places_an_online_job_and_refuses_what_online_cannot_do(): void
    {
        $user = $this->customer(500);
        Sanctum::actingAs($user);
        $body = $this->jobPayload() + ['payment_method' => 'online', 'client_token' => 'o1'];

        $this->postJson('/api/v1/courier/orders', $body)->assertOk()->assertJsonPath('data.status', 'pending_payment');
        $this->postJson('/api/v1/courier/orders', $body)->assertOk(); // a retry is the same job
        $this->assertSame(1, CourierOrder::query()->count());

        // A tip is wallet-only; online with the sender not paying makes no sense either.
        $this->postJson('/api/v1/courier/orders', ['client_token' => 'o2', 'tip_amount' => 10] + $body)
            ->assertStatus(422)->assertJsonPath('error_code', 'tip_wallet_only');
        $this->postJson('/api/v1/courier/orders', ['client_token' => 'o3', 'payer' => 'recipient'] + $body)
            ->assertStatus(422)->assertJsonPath('error_code', 'online_sender_only');

        $this->gateways = [];
        $this->postJson('/api/v1/courier/orders', ['client_token' => 'o4'] + $body)
            ->assertStatus(422)->assertJsonPath('error_code', 'online_unavailable');
    }

    // ---- the gateway's guard ----------------------------------------------------------------

    public function test_a_payment_is_only_opened_for_the_right_job_amount_and_payer(): void
    {
        $user = $this->customer();
        $order = $this->online($user);
        $validator = app(CourierPaymentValidator::class);
        $ok = ['courier_order_id' => $order->id, 'user_id' => $user->id, 'amount' => (float) $order->total_price];

        $validator->assertCanPay($ok); // fine

        $cases = [
            'courier_order_id' => [['courier_order_id' => 'nope'] + $ok, 'Order not found.'],
            'wrong user' => [['user_id' => $user->id + 99] + $ok, 'Order does not belong to this user.'],
            'amount' => [['amount' => 1.0] + $ok, 'Payment amount does not match order total.'],
        ];
        foreach ($cases as $name => [$request, $message]) {
            try {
                $validator->assertCanPay($request);
                $this->fail("$name should be refused");
            } catch (ValidationException $e) {
                $this->assertContains($message, collect($e->errors())->flatten()->all(), $name);
            }
        }

        $this->pay($order);
        try {
            $validator->assertCanPay($ok);
            $this->fail('a paid job cannot be paid again');
        } catch (ValidationException $e) {
            $this->assertContains('Order is already paid.', collect($e->errors())->flatten()->all());
        }
    }

    public function test_a_wallet_or_cash_job_cannot_be_paid_online(): void
    {
        $user = $this->customer(500);
        $wallet = app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $user->id, 'payment_method' => 'cash']);

        $this->expectException(ValidationException::class);
        app(CourierPaymentValidator::class)->assertCanPay(['courier_order_id' => $wallet->id, 'user_id' => $user->id, 'amount' => (float) $wallet->total_price]);
    }

    // ---- paying -----------------------------------------------------------------------------

    public function test_a_confirmed_payment_releases_the_job_to_drivers_and_announces_it(): void
    {
        $user = $this->customer();
        $order = $this->online($user);
        $this->assertCount(0, app(CourierPoolService::class)->poolFor($this->makeDriver(), 12.9, 77.6));

        $payment = $this->pay($order);

        $fresh = CourierOrder::find($order->id);
        $this->assertTrue((bool) $fresh->is_paid);
        $this->assertSame('pooled', $fresh->status);
        $this->assertSame('courier', $payment->payment_for);
        $this->assertSame($order->id, $payment->courier_order_id);
        $this->assertCount(1, app(CourierPoolService::class)->poolFor($this->makeDriver(), 12.9, 77.6), 'now offered');
        $this->assertContains('placed', $this->events());
    }

    public function test_the_two_callbacks_a_gateway_sends_release_it_once(): void
    {
        $user = $this->customer();
        $order = $this->online($user);
        $flow = $this->gatewayFlow();
        $payment = $flow->start(['user_id' => $user->id, 'courier_order_id' => $order->id, 'amount' => (float) $order->total_price, 'payment_for' => 'courier']);
        $verified = new VerifiedPayment('razorpay', 'pay_1', (float) $order->total_price, 'PHP');

        $flow->confirm($payment->id, $verified); // the browser return
        $flow->confirm($payment->id, $verified); // the webhook

        $this->assertSame(1, count(array_keys($this->events(), 'placed')), 'announced once');
        $this->assertSame(1, \DB::table('courier_claim_history')->count() + 1, 'no stray claim rows');
        $this->assertSame('pooled', CourierOrder::find($order->id)->status);
    }

    public function test_too_little_money_or_the_wrong_amount_does_not_release_the_job(): void
    {
        $order = $this->online($this->customer());
        $flow = $this->gatewayFlow();
        $payment = $flow->start(['user_id' => $order->user_id, 'courier_order_id' => $order->id, 'amount' => (float) $order->total_price, 'payment_for' => 'courier']);

        try {
            $flow->confirm($payment->id, new VerifiedPayment('razorpay', 'pay_short', (float) $order->total_price - 5, 'PHP'));
            $this->fail('an under-payment must be refused');
        } catch (PaymentVerificationException) {
        }

        $this->assertSame('pending_payment', CourierOrder::find($order->id)->status);
        $this->assertFalse((bool) CourierOrder::find($order->id)->is_paid);
    }

    public function test_an_unfinished_payment_attempt_is_reused_not_duplicated(): void
    {
        $order = $this->online($this->customer());
        $flow = $this->gatewayFlow();
        $request = ['user_id' => $order->user_id, 'courier_order_id' => $order->id, 'amount' => (float) $order->total_price, 'payment_for' => 'courier'];

        $a = $flow->start($request);
        $b = $flow->start($request);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, PaymentRequest::query()->count());
    }

    public function test_a_payment_for_a_scheduled_far_off_job_is_held_until_its_time(): void
    {
        $order = $this->online($this->customer(), ['service_level' => 'scheduled', 'scheduled_at' => now()->addDays(2)->toIso8601String()]);

        $this->pay($order);

        $fresh = CourierOrder::find($order->id);
        $this->assertTrue((bool) $fresh->is_paid);
        $this->assertSame('placed', $fresh->status, 'paid, and waiting for its day like any scheduled job');
    }

    public function test_a_payment_that_arrives_after_the_job_ended_goes_to_the_wallet_once(): void
    {
        $user = $this->customer(10);
        $order = $this->online($user);
        $flow = $this->gatewayFlow();
        $payment = $flow->start(['user_id' => $user->id, 'courier_order_id' => $order->id, 'amount' => (float) $order->total_price, 'payment_for' => 'courier']);
        app(CourierOrderService::class)->cancel($order->fresh(), null, 'customer'); // they gave up while paying
        $verified = new VerifiedPayment('razorpay', 'pay_late', (float) $order->total_price, 'PHP');

        $flow->confirm($payment->id, $verified);
        $flow->confirm($payment->id, $verified);

        $this->assertSame('cancelled', CourierOrder::find($order->id)->status, 'never revived');
        $this->assertEqualsWithDelta(10 + (float) $order->total_price, $this->walletBalance($user->id), 0.01);
        $this->assertSame(1, UserWalletHistory::query()->where('remarks', 'courier_online_payment_refund')->count());
    }

    // ---- what happens next, money-wise ------------------------------------------------------

    public function test_a_delivered_online_job_pays_the_driver_from_the_platform_with_no_cash_owed(): void
    {
        $order = $this->online($this->customer());
        $this->pay($order);
        $driver = $this->makeDriver();

        $done = $this->attempt($order->fresh(), $driver, [null]);

        $this->assertSame('completed', $done->status);
        $this->assertEqualsWithDelta((float) $done->driver_amount, (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance'), 0.01);
        $this->assertSame(0, \DB::table('driver_cash_ledger')->where('courier_order_id', $order->id)->count(), 'no cash was ever collected');
    }

    public function test_cancelling_a_paid_online_job_refunds_the_wallet_and_keeps_the_fee_after_the_free_window(): void
    {
        $this->setting('courier_cancel_fee_enabled', '1');
        $this->setting('courier_cancel_fee_percent', '20');
        $this->setting('courier_cancel_free_minutes', '2');
        $user = $this->customer(0);
        $order = $this->online($user);
        $this->pay($order);
        app(CourierPoolService::class)->claim($this->makeDriver(), $order->id);
        CourierOrder::whereKey($order->id)->update(['claimed_at' => now()->subMinutes(10)]);
        Sanctum::actingAs($user);

        $quote = $this->postJson("/api/v1/courier/orders/{$order->id}/cancellation-quote")->assertOk()->json('data');
        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => 'changed_mind'])->assertOk();

        $fee = round((float) $order->total_price * 0.2, 2);
        $this->assertEquals($fee, $quote['fee']);
        $this->assertSame('wallet', $quote['refund_to']);
        $this->assertEqualsWithDelta((float) $order->total_price - $fee, $this->walletBalance($user->id), 0.01, 'refunded to the wallet, less the fee');
        $this->assertFalse((bool) CourierOrder::find($order->id)->is_paid);
    }

    public function test_an_online_job_that_fails_is_refunded_in_full_to_the_wallet(): void
    {
        $user = $this->customer(0);
        $order = $this->online($user);
        $this->pay($order);
        $driver = $this->makeDriver();
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);

        app(\Modules\Courier\Services\CourierStopService::class)->fail($driver, $claimed->stops[0]->id, 'sender_unavailable');

        $this->assertEqualsWithDelta((float) $order->total_price, $this->walletBalance($user->id), 0.01);
    }

    public function test_an_unpaid_job_can_be_cancelled_by_the_customer_with_nothing_to_refund_and_the_promo_back(): void
    {
        $user = $this->customer(50);
        CourierPromoCode::query()->create(['code' => 'SAVE20', 'type' => 'percent', 'value' => 20, 'active' => true, 'per_user_limit' => 1]);
        $order = $this->online($user, ['promo_code' => 'SAVE20']);
        Sanctum::actingAs($user);

        $quote = $this->postJson("/api/v1/courier/orders/{$order->id}/cancellation-quote")->assertOk()->json('data');
        $this->assertTrue($quote['can_cancel']);
        $this->assertEquals(0, $quote['refund_total']);

        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel", ['reason' => 'changed_mind'])->assertOk();

        $this->assertSame('cancelled', CourierOrder::find($order->id)->status);
        $this->assertEquals(50, $this->walletBalance($user->id));
        $this->assertNotNull(CourierPromoCodeUsage::query()->first()->released_at, 'nothing was paid, so the code is theirs again');
    }

    // ---- not paid in time -------------------------------------------------------------------

    public function test_jobs_nobody_paid_for_are_cancelled_after_the_time_limit_and_only_those(): void
    {
        $user = $this->customer();
        $stale = $this->online($user);
        $fresh = $this->online($user);
        $paid = $this->online($user);
        $this->pay($paid);
        $cash = app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $user->id, 'payment_method' => 'cash']);
        foreach ([$stale, $paid, $cash] as $o) {
            CourierOrder::whereKey($o->id)->update(['created_at' => now()->subMinutes(30)]);
        }
        CourierPromoCode::query()->create(['code' => 'SAVE20', 'type' => 'percent', 'value' => 20, 'active' => true]);

        $this->artisan('courier:cancel-unpaid')->expectsOutputToContain('Cancelled 1 unpaid')->assertSuccessful();

        $gone = CourierOrder::find($stale->id);
        $this->assertSame('cancelled', $gone->status);
        $this->assertSame('payment_timeout', $gone->cancellation_reason_code);
        $this->assertSame('system', $gone->cancelled_by);
        $this->assertSame('pending_payment', CourierOrder::find($fresh->id)->status, 'still within the time limit');
        $this->assertSame('pooled', CourierOrder::find($paid->id)->status);
        $this->assertSame('pooled', CourierOrder::find($cash->id)->status);
        $this->assertContains('cancelled', $this->events(), 'the customer is told');
    }

    public function test_the_time_limit_is_a_setting(): void
    {
        $order = $this->online($this->customer());
        CourierOrder::whereKey($order->id)->update(['created_at' => now()->subMinutes(30)]);
        $this->setting('courier_unpaid_cancel_minutes', '60');

        $this->artisan('courier:cancel-unpaid')->expectsOutputToContain('Cancelled 0 unpaid')->assertSuccessful();
        $this->assertSame('pending_payment', CourierOrder::find($order->id)->status);

        $this->setting('courier_unpaid_cancel_minutes', '20');
        $this->artisan('courier:cancel-unpaid')->expectsOutputToContain('Cancelled 1 unpaid')->assertSuccessful();
    }

    // ---- other parts of the module ----------------------------------------------------------

    public function test_a_return_fee_for_an_online_customer_comes_from_the_wallet_if_it_can_or_is_collected_in_cash(): void
    {
        $this->setting('courier_return_enabled', '1');
        $withWallet = $this->customer(0);
        $order = $this->online($withWallet);
        $this->pay($order);
        UserWallet::query()->where('user_id', $withWallet->id)->update(['amount_balance' => 1000]);
        $a = $this->returnJob($this->attempt($order->fresh(), $this->makeDriver()));
        $this->assertSame('wallet', $a->payment_method);
        $this->assertSame('paid', $a->return_fee_status);

        $noWallet = $this->customer(0);
        $order2 = $this->online($noWallet);
        $this->pay($order2);
        $b = $this->returnJob($this->attempt($order2->fresh(), $this->makeDriver()));
        // The online fare comes back as wallet credit when the job fails, which covers a fee of half of it.
        $this->assertContains($b->return_fee_status, ['paid', 'cash']);
        $this->assertNotSame('unpaid', $b->return_fee_status, 'an online customer is never left owing');
    }

    public function test_admin_sees_the_state_awaiting_payment(): void
    {
        $this->assertSame('Awaiting payment', collect(json_decode(shell_exec('node -e "const s=require(\'fs\').readFileSync(\'modules/Courier/resources/js/composables/courierStatus.js\',\'utf8\');const m=s.match(/pending_payment\', label: \'([^\']+)\'/);console.log(JSON.stringify([m&&m[1]]))"'), true))->first());
    }
}
