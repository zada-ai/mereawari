<?php

namespace Tests\Feature\Courier;

use App\Models\Payment\UserWalletHistory;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;

class CourierPaymentTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
    }

    private function walletJob(int $userId, array $overrides = []): CourierOrder
    {
        return $this->createJob($overrides + ['user_id' => $userId, 'payment_method' => 'wallet']);
    }

    public function test_wallet_payment_debits_the_exact_total_and_marks_the_job_paid(): void
    {
        $customer = $this->makeCustomer(500);

        $order = $this->walletJob($customer->id);

        $this->assertTrue((bool) $order->is_paid);
        $this->assertEqualsWithDelta(500 - (float) $order->total_price, $this->walletBalance($customer->id), 0.001);
        $history = UserWalletHistory::query()->where('user_id', $customer->id)->sole();
        $this->assertSame('courier_order_payment', $history->remarks);
        $this->assertFalse((bool) $history->is_credit);
        $this->assertSame($order->id, $history->transaction_id);
        $this->assertEqualsWithDelta((float) $order->total_price, (float) $history->amount, 0.001);
    }

    public function test_insufficient_balance_creates_nothing_and_charges_nothing(): void
    {
        $customer = $this->makeCustomer(10);

        try {
            $this->walletJob($customer->id);
            $this->fail('Should be refused');
        } catch (CourierException $e) {
            $this->assertSame('insufficient_wallet', $e->errorCode);
        }

        $this->assertSame(0, CourierOrder::count());
        $this->assertEquals(10, $this->walletBalance($customer->id));
        $this->assertSame(0, UserWalletHistory::count());
        $this->assertSame(0, \DB::table('courier_stops')->count(), 'the whole order must roll back');
    }

    public function test_wallet_needs_a_customer_and_a_sender_payer(): void
    {
        try {
            $this->createJob(['payment_method' => 'wallet']); // walk-in, no account
            $this->fail('Should be refused');
        } catch (CourierException $e) {
            $this->assertSame('wallet_needs_customer', $e->errorCode);
        }

        $customer = $this->makeCustomer(500);
        try {
            $this->walletJob($customer->id, ['payer' => 'recipient']);
            $this->fail('Should be refused');
        } catch (CourierException $e) {
            $this->assertSame('wallet_sender_only', $e->errorCode);
        }
        $this->assertEquals(500, $this->walletBalance($customer->id));
    }

    public function test_methods_we_do_not_implement_are_refused(): void
    {
        foreach (['card', 'upi'] as $method) {
            try {
                $this->createJob(['payment_method' => $method]);
                $this->fail("$method should be refused");
            } catch (CourierException $e) {
                $this->assertSame('unsupported_payment_method', $e->errorCode);
            }
        }
        $this->assertSame(0, CourierOrder::count());
    }

    public function test_online_needs_a_customer_account_and_a_gateway_that_is_switched_on(): void
    {
        foreach ([
            [['payment_method' => 'online'], 'online_needs_customer'],
            [['payment_method' => 'online', 'user_id' => $this->makeCustomer()->id], 'online_unavailable'], // no gateway in this test
        ] as [$extra, $code]) {
            try {
                $this->createJob($extra);
                $this->fail('online should be refused here');
            } catch (CourierException $e) {
                $this->assertSame($code, $e->errorCode);
            }
        }
        $this->assertSame(0, CourierOrder::count());
    }

    public function test_cash_jobs_touch_no_wallet(): void
    {
        $customer = $this->makeCustomer(500);

        $order = $this->createJob(['user_id' => $customer->id, 'payment_method' => 'cash']);

        $this->assertFalse((bool) $order->is_paid);
        $this->assertEquals(500, $this->walletBalance($customer->id));
        $this->assertSame(0, UserWalletHistory::count());
    }

    public function test_cancelling_a_wallet_job_refunds_it_in_full_exactly_once(): void
    {
        $customer = $this->makeCustomer(500);
        $order = $this->walletJob($customer->id);
        $service = app(CourierOrderService::class);

        $service->cancel($order);

        $this->assertEquals(500, $this->walletBalance($customer->id));
        $this->assertFalse((bool) $order->fresh()->is_paid);
        $refund = UserWalletHistory::query()->where('remarks', 'courier_order_refund')->sole();
        $this->assertTrue((bool) $refund->is_credit);

        // A second cancel is refused outright, and a direct second refund pays nothing.
        try {
            $service->cancel($order->fresh());
        } catch (CourierException) {
        }
        $this->assertFalse(app(\Modules\Courier\Services\CourierPaymentService::class)->refundWallet($order->fresh()));
        $this->assertEquals(500, $this->walletBalance($customer->id));
        $this->assertSame(1, UserWalletHistory::query()->where('remarks', 'courier_order_refund')->count());
    }

    public function test_cancelling_an_unpaid_cash_job_refunds_nothing(): void
    {
        $customer = $this->makeCustomer(500);
        $order = $this->createJob(['user_id' => $customer->id]);

        app(CourierOrderService::class)->cancel($order);

        $this->assertEquals(500, $this->walletBalance($customer->id));
        $this->assertSame(0, UserWalletHistory::count());
    }

    public function test_an_unclaimed_wallet_job_is_refunded_when_it_expires(): void
    {
        $customer = $this->makeCustomer(500);
        $order = $this->walletJob($customer->id);
        $order->update(['pool_expires_at' => now()->subMinute()]);

        $this->assertSame(1, app(CourierPoolService::class)->expireStale());

        $this->assertSame('expired', $order->fresh()->status);
        $this->assertEquals(500, $this->walletBalance($customer->id));
        $this->assertFalse((bool) $order->fresh()->is_paid);
    }

    public function test_dispatcher_wallet_booking_charges_the_chosen_customer(): void
    {
        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $customer = $this->makeCustomer(500);

        $res = $this->postJson('/courier/admin/orders', $this->jobPayload() + ['user_id' => $customer->id, 'payment_method' => 'wallet'])->assertOk();

        $order = CourierOrder::find($res->json('order_id'));
        $this->assertTrue((bool) $order->is_paid);
        $this->assertEqualsWithDelta(500 - (float) $order->total_price, $this->walletBalance($customer->id), 0.001);

        $this->postJson('/courier/admin/orders', $this->jobPayload() + ['payment_method' => 'card'])->assertStatus(422);
        $this->postJson('/courier/admin/orders', $this->jobPayload() + ['payment_method' => 'wallet'])
            ->assertStatus(422)->assertJsonPath('error_code', 'wallet_needs_customer');
    }
}
