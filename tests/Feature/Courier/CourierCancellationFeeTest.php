<?php

namespace Tests\Feature\Courier;

use App\Models\Payment\UserWallet;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;

class CourierCancellationFeeTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('courier_cancel_fee_enabled', '1');
        $this->setting('courier_cancel_fee_percent', '20');
        $this->setting('courier_cancel_fee_min', '0');
        $this->setting('courier_cancel_fee_max', '0');
        $this->setting('courier_cancel_free_minutes', '2');
    }

    private function booked(string $method)
    {
        $customer = $this->makeCustomer(1000);

        return $this->createJob(['payment_method' => $method, 'user_id' => $customer->id]);
    }

    private function claimed(string $method = 'wallet', int $claimedMinutesAgo = 10): CourierOrder
    {
        $order = $this->booked($method);
        app(CourierPoolService::class)->claim($this->makeDriver(), $order->id);
        CourierOrder::whereKey($order->id)->update(['claimed_at' => now()->subMinutes($claimedMinutesAgo)]);

        return CourierOrder::find($order->id);
    }

    private function balance(CourierOrder $o): float
    {
        return (float) UserWallet::where('user_id', $o->user_id)->value('amount_balance');
    }

    private function cancel(CourierOrder $o, string $by = 'customer'): CourierOrder
    {
        return app(CourierOrderService::class)->cancel($o, null, $by);
    }

    public function test_customer_cancelling_after_the_free_window_loses_the_percentage_from_the_refund(): void
    {
        $order = $this->claimed();
        $before = $this->balance($order);
        $total = (float) $order->total_price;

        $done = $this->cancel($order);

        $fee = round($total * 0.2, 2);
        $this->assertEquals($fee, (float) $done->cancellation_fee);
        $this->assertEqualsWithDelta($before + $total - $fee, $this->balance($order), 0.01);
        $this->assertFalse((bool) $done->is_paid);
    }

    public function test_within_the_free_window_nothing_is_charged(): void
    {
        $order = $this->claimed('wallet', 1);
        $before = $this->balance($order);

        $done = $this->cancel($order);

        $this->assertEquals(0, (float) $done->cancellation_fee);
        $this->assertEqualsWithDelta($before + (float) $order->total_price, $this->balance($order), 0.01);
    }

    public function test_cancelling_while_still_in_the_pool_is_free(): void
    {
        $order = $this->booked('wallet');
        $before = $this->balance($order);

        $done = $this->cancel($order);

        $this->assertEquals(0, (float) $done->cancellation_fee);
        $this->assertEqualsWithDelta($before + (float) $order->total_price, $this->balance($order), 0.01);
    }

    /** @dataProvider notCustomers */
    public function test_only_the_customer_is_charged(string $by): void
    {
        $order = $this->claimed();
        $before = $this->balance($order);

        $done = $this->cancel($order, $by);

        $this->assertEquals(0, (float) $done->cancellation_fee);
        $this->assertEqualsWithDelta($before + (float) $order->total_price, $this->balance($order), 0.01);
    }

    public static function notCustomers(): array
    {
        return ['dispatcher' => ['dispatcher'], 'system' => ['system']];
    }

    public function test_a_cash_job_has_nothing_to_keep_so_no_fee(): void
    {
        $done = $this->cancel($this->claimed('cash'));

        $this->assertEquals(0, (float) $done->cancellation_fee);
    }

    public function test_the_minimum_and_maximum_bound_the_fee(): void
    {
        $this->setting('courier_cancel_fee_min', '500');
        $this->assertEquals(min(500, (float) ($o = $this->claimed())->total_price), (float) $this->cancel($o)->cancellation_fee, 'a minimum above the fare is capped at the fare');

        $this->setting('courier_cancel_fee_min', '0');
        $this->setting('courier_cancel_fee_max', '3');
        $this->assertEquals(3, (float) $this->cancel($this->claimed())->cancellation_fee);
    }

    public function test_it_can_be_switched_off(): void
    {
        $this->setting('courier_cancel_fee_enabled', '0');

        $this->assertEquals(0, (float) $this->cancel($this->claimed())->cancellation_fee);
    }

    public function test_a_fee_as_large_as_the_fare_refunds_nothing_but_still_ends_the_payment(): void
    {
        $this->setting('courier_cancel_fee_percent', '100');
        $order = $this->claimed();
        $before = $this->balance($order);

        $done = $this->cancel($order);

        $this->assertEqualsWithDelta($before, $this->balance($order), 0.001);
        $this->assertFalse((bool) $done->is_paid);
        $this->assertEquals((float) $order->total_price, (float) $done->cancellation_fee);
    }

    public function test_the_customer_is_told_what_cancelling_would_cost_before_they_confirm(): void
    {
        $order = $this->claimed();

        $detail = \Modules\Courier\Support\CourierCustomerPresenter::detail($order);

        $this->assertEquals(round((float) $order->total_price * 0.2, 2), $detail['cancel_fee_now']);
        $this->assertEquals(0, $detail['cancellation_fee']);
    }
}
