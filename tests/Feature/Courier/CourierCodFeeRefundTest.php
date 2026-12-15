<?php

namespace Tests\Feature\Courier;

use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

/**
 * The COD handling fee (goods cash x the rule's cod_fee_percent) is charged up front. A COD drop-off that
 * fails collects no goods cash, so the fee for it goes back with the other undelivered charges.
 * Pricing: cod_fee_percent 2, small parcels (no size add-on), extra stop 15.
 */
class CourierCodFeeRefundTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        CourierPricingRule::query()->update(['cod_fee_percent' => 2]);
        $this->setting('food_cod_outstanding_limit', '100000');
        $this->setting('courier_partial_refund_enabled', '1');
        $this->setting('courier_service_tax_percent', '0');
    }

    /**
     * One pickup, one small parcel per entry in $cods (the goods cash for that drop). Drops in $fail fail.
     *
     * @param  list<float>  $cods
     * @param  list<int>  $fail
     */
    private function run_(array $cods, array $fail, array $overrides = []): CourierOrder
    {
        $driver = $this->makeDriver();
        $payload = $this->jobPayload($overrides);
        $payload['stops'] = [['type' => 'pickup', 'address' => 'P', 'latitude' => 12.90, 'longitude' => 77.60]];
        $payload['parcels'] = [];
        foreach ($cods as $i => $cod) {
            $payload['stops'][] = ['type' => 'dropoff', 'address' => 'D'.($i + 1), 'latitude' => 12.91 + $i * 0.01, 'longitude' => 77.60, 'cod_amount' => $cod];
            $payload['parcels'][] = ['pickup_index' => 0, 'dropoff_index' => $i + 1, 'weight_kg' => 2];
        }

        $order = app(CourierOrderService::class)->create($payload);
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        $stops->arrive($driver, $claimed->stops[0]->id);
        $stops->complete($driver, $claimed->stops[0]->id);
        foreach ($claimed->stops->where('type', 'dropoff')->values() as $i => $drop) {
            $stops->arrive($driver, $drop->id);
            in_array($i, $fail, true)
                ? $stops->fail($driver, $drop->id, 'recipient_unavailable')
                : $stops->complete($driver, $drop->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);
        }

        return CourierOrder::find($order->id);
    }

    private function customerJob(): array
    {
        return ['user_id' => $this->makeCustomer(1000)->id, 'payment_method' => 'wallet'];
    }

    public function test_the_fee_is_recorded_separately_from_the_rest_of_the_surcharge(): void
    {
        $order = $this->run_([100, 300], [], $this->customerJob());

        $this->assertEquals(8, (float) $order->cod_fee, '2% of 400');
        $this->assertEquals(8, (float) $order->surcharge);
    }

    public function test_a_minimum_fare_top_up_is_not_counted_as_cod_fee(): void
    {
        CourierPricingRule::query()->update(['min_fare' => 500]);

        $order = $this->run_([100], [], $this->customerJob());

        $this->assertEquals(2, (float) $order->cod_fee);
        $this->assertGreaterThan(2, (float) $order->surcharge, 'the top-up sits in surcharge but not in cod_fee');
    }

    public function test_a_failed_cod_drop_gives_back_its_share_of_the_fee_plus_the_stop_fee(): void
    {
        // Two drops: 100 and 300 goods cash. The 300 one fails: 300/400 of the 8 fee = 6, plus one extra-stop fee (15).
        $order = $this->run_([100, 300], [1], $this->customerJob());

        $this->assertSame('completed', $order->status);
        $this->assertEquals(6 + 15, (float) $order->partial_refund_amount);
        $this->assertSame('paid', $order->partial_refund_status);
        $this->assertEqualsWithDelta(1000 - (float) $order->total_price + 21, $this->walletBalance($order->user_id), 0.01);
    }

    public function test_the_fee_of_a_delivered_cod_drop_stays_charged(): void
    {
        $order = $this->run_([100, 300], [0], $this->customerJob());

        $this->assertEquals(2 + 15, (float) $order->partial_refund_amount, 'only the failed 100 drop: 2 of the 8 fee + the stop fee');
    }

    public function test_a_failed_drop_without_goods_cash_refunds_no_cod_fee(): void
    {
        $order = $this->run_([0, 300], [0], $this->customerJob());

        $this->assertEquals(15, (float) $order->partial_refund_amount, 'nothing was to be collected there, so only the stop fee');
    }

    public function test_tax_is_returned_on_the_fee_too(): void
    {
        $this->setting('courier_service_tax_percent', '10');

        $order = $this->run_([100, 300], [1], $this->customerJob());

        $this->assertEqualsWithDelta((6 + 15) * 1.10, (float) $order->partial_refund_amount, 0.01);
    }

    public function test_a_job_without_goods_cash_is_unchanged(): void
    {
        $order = $this->run_([0, 0], [1], $this->customerJob());

        $this->assertEquals(15, (float) $order->partial_refund_amount);
        $this->assertEquals(0, (float) $order->cod_fee);
    }

    public function test_an_older_job_with_no_recorded_fee_refunds_none_of_it(): void
    {
        $order = $this->run_([100, 300], [], $this->customerJob());
        // simulate a job priced before the fee was recorded, with a COD drop that then failed
        CourierOrder::whereKey($order->id)->update(['cod_fee' => 0, 'partial_refund_status' => null]);
        $stop = $order->stops()->where('cod_amount', 300)->first();
        $stop->update(['status' => 'failed']);
        $order->parcels()->where('dropoff_stop_id', $stop->id)->update(['status' => 'failed']);

        $this->assertEquals(15, app(\Modules\Courier\Services\CourierPartialRefundService::class)->amountFor(CourierOrder::find($order->id))['amount']);
    }
}
