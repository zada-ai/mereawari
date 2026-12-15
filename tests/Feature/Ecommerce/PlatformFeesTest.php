<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Modules\Courier\Services\CourierStopService;
use Modules\Ecommerce\Exceptions\EcommerceCheckoutException;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceOrderPresenter;
use Modules\Ecommerce\Services\EcommerceReportService;

/**
 * B1: the customer's convenience fee (platform revenue, split over the seller shares, never seller money), the minimum
 * order, and the delivery code switch.
 */
class PlatformFeesTest extends EcommerceReturnTestCase
{
    private function set(string $name, string $value): void
    {
        Setting::query()->updateOrCreate(['name' => $name], ['value' => $value]);
        Setting::clearSettingsCache();
    }

    private function quote(): array
    {
        return app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
    }

    /** A cart with Tee (100) x2 from the first seller and a Mug (50) x1 from a second one. */
    private function twoSellerCart(): void
    {
        $second = $this->makeSeller('Two', self::ZONE_A, ['latitude' => 11.5, 'longitude' => 77.6]);
        $this->liveProduct($second, \Modules\Ecommerce\Models\EcommerceCategory::query()->value('id'), 'Mug', 50, ['One' => 10]);
        $cart = app(EcommerceCartService::class);
        $cart->addItem($this->user, EcommerceProductVariant::query()->where('sku', 'like', 'TEE%')->value('id'), 2, self::ZONE_A);
        $cart->addItem($this->user, EcommerceProductVariant::query()->where('sku', 'like', 'MUG%')->value('id'), 1, self::ZONE_A);
    }

    // ------------------------------------------------------------------ convenience fee

    public function test_no_fee_by_default(): void
    {
        $this->twoSellerCart();
        $q = $this->quote();

        $this->assertEquals(0, $q['totals']['platform_fee_total']);
        $this->assertSame([0.0, 0.0], array_column($q['groups'], 'platform_fee'));
    }

    public function test_a_fixed_fee_is_split_by_items_adds_up_exactly_and_is_never_seller_money(): void
    {
        $this->twoSellerCart();
        $before = $this->quote();
        $this->set('ecommerce_convenience_fee', '10');
        $q = $this->quote();

        $this->assertEquals(10, $q['totals']['platform_fee_total']);
        $this->assertEquals(10, round(array_sum(array_column($q['groups'], 'platform_fee')), 2), 'the shares add up to the fee, to the paisa');
        $this->assertEquals([8.0, 2.0], array_column($q['groups'], 'platform_fee'), 'split 200 : 50 by items');
        $this->assertEquals(round($before['totals']['grand_total'] + 10, 2), $q['totals']['grand_total']);
        foreach ($q['groups'] as $i => $g) {
            $this->assertEquals($before['groups'][$i]['seller_net'], $g['seller_net'], 'the fee is not the seller\'s');
            $this->assertEquals($before['groups'][$i]['commission_amount'], $g['commission_amount']);
            $this->assertEquals(round($before['groups'][$i]['total'] + $g['platform_fee'], 2), $g['total']);
        }
        $this->assertNotSame($before['quote_token'], $q['quote_token'], 'a fee change invalidates a quote the customer saw');
    }

    public function test_an_odd_split_gives_the_rounding_to_the_last_share(): void
    {
        $this->twoSellerCart();
        $this->set('ecommerce_convenience_fee', '10.01');
        $parts = array_column($this->quote()['groups'], 'platform_fee');

        $this->assertEquals(10.01, round(array_sum($parts), 2));
        $this->assertEquals(8.01, $parts[0]);   // 200/250 of 10.01 = 8.008
    }

    public function test_equal_shares_that_both_round_up_still_add_up_to_the_fee(): void
    {
        $this->twoSellerCart();
        app(EcommerceCartService::class)->addItem($this->user, EcommerceProductVariant::query()->where('sku', 'like', 'MUG%')->value('id'), 3, self::ZONE_A);   // Mug x4 = 200, same as the Tees
        $this->set('ecommerce_convenience_fee', '0.01');
        $parts = array_column($this->quote()['groups'], 'platform_fee');

        $this->assertEquals(0.01, round(array_sum($parts), 2), 'two halves of half a paisa must not become two paise');
    }

    public function test_a_percent_fee_is_a_share_of_the_items_and_capped_at_100(): void
    {
        $this->twoSellerCart();
        $this->set('ecommerce_convenience_fee_type', 'percent');
        $this->set('ecommerce_convenience_fee', '2');
        $this->assertEquals(5, $this->quote()['totals']['platform_fee_total'], '2% of 250');

        $this->set('ecommerce_convenience_fee', '500');
        $this->assertEquals(250, $this->quote()['totals']['platform_fee_total'], 'never more than the items');
    }

    public function test_the_placed_order_stores_the_fee_charges_it_and_a_cancel_gives_it_back(): void
    {
        $this->set('ecommerce_convenience_fee', '10');
        DB::table('user_wallet')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->user->id, 'amount_balance' => 5000, 'amount_added' => 5000, 'amount_spent' => 0]);
        $order = $this->place('wallet', 2);
        $sub = $order->subOrders[0];

        $this->assertEquals(10, $order->platform_fee_total);
        $this->assertEquals(10, $sub->platform_fee);
        $this->assertEquals(round($sub->items_total + $sub->tax_total + $sub->shipping_fee + $sub->handling_fee + 10, 2), $sub->total);
        $this->assertEquals($order->grand_total, $sub->total);
        $this->assertEquals(5000 - $order->grand_total, $this->wallet());

        app(\Modules\Ecommerce\Services\EcommerceOrderService::class)->cancelByCustomer($sub->id, $this->user);

        $this->assertEquals(5000.0, $this->wallet(), 'a cancel before the seller confirms returns everything, the fee too');
    }

    public function test_the_courier_collects_the_fee_in_cash_with_the_share(): void
    {
        $this->set('ecommerce_convenience_fee', '10');
        $sub = $this->packed('cod', 2);

        $this->assertEquals((float) $sub->fresh()->total, (float) $this->courierJob($sub)->stops->firstWhere('type', 'dropoff')->cod_amount);
        $this->assertEquals(10, $sub->fresh()->platform_fee);
    }

    public function test_a_customer_fault_failed_delivery_keeps_the_fee_with_the_delivery_charge(): void
    {
        $this->set('ecommerce_convenience_fee', '10');
        $sub = $this->packed('wallet', 2);
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        $drop = $this->arriveAtDropoff($sub, $driver);
        app(CourierStopService::class)->fail($driver, $drop->id, 'recipient_unavailable');

        $fresh = $sub->fresh();
        $this->assertSame('customer', $fresh->delivery_fault);
        $this->assertEquals(round($fresh->total - $fresh->shipping_fee - 10, 2), $fresh->refunded_amount);
    }

    public function test_a_return_does_not_hand_back_the_fee_and_the_books_show_it_as_platform_revenue(): void
    {
        $this->set('ecommerce_convenience_fee', '10');
        $sub = $this->delivered();
        $r = $this->received($sub, $this->linesFor($sub, 2, 3), 'defective');   // every line: a whole-order return
        $this->returns()->sellerAccept($r->id, $this->seller->id, false);

        $fresh = $sub->fresh();
        $this->assertEqualsWithDelta($fresh->total - 10, $fresh->refunded_amount, 0.02, 'everything but the fee goes back');

        $row = app(EcommerceReportService::class)->build('finance', null, null)['rows'][0];
        $this->assertEquals(10, $row['platform_fee']);
        $this->assertEquals(round($row['net_commission'] + 10, 2), $row['platform_revenue']);

        $order = app(EcommerceReportService::class)->build('orders', null, null)['rows'][0];
        $this->assertEquals(10, $order['platform_fee']);
        $inv = app(\Modules\Ecommerce\Services\EcommerceOrderInvoicePresenter::class)->build($sub->order->fresh(), 'customer');
        $this->assertEquals(10, $inv['totals']['platform_fee']);
        $this->assertEquals($sub->order->fresh()->grand_total, $inv['totals']['total']);
    }

    public function test_the_apis_show_the_fee(): void
    {
        $this->set('ecommerce_convenience_fee', '10');
        $order = $this->place('cod', 2);
        $data = app(EcommerceOrderPresenter::class)->order($order->fresh());

        $this->assertEquals(10, $data['platform_fee_total']);
        $this->assertEquals(10, $data['sub_orders'][0]['platform_fee']);
    }

    // ------------------------------------------------------------------ minimum order

    public function test_the_marketplace_minimum_blocks_a_small_basket_and_says_so_per_seller(): void
    {
        $this->set('ecommerce_minimum_order_value', '300');
        $this->twoSellerCart();   // Tee 200, Mug 50
        $q = $this->quote();

        $this->assertFalse($q['placeable']);
        foreach ($q['groups'] as $g) {
            $this->assertSame('minimum_order', $g['minimum_order_error']['code']);
            $this->assertEquals(300, $g['minimum_order']);
        }
        $this->assertStringContainsString('300.00', $q['groups'][0]['minimum_order_error']['message']);
    }

    public function test_a_sellers_own_minimum_wins_and_the_checkout_refuses_a_small_basket(): void
    {
        $this->set('ecommerce_minimum_order_value', '1000');
        DB::table('ecommerce_stores')->where('id', $this->seller->id)->update(['minimum_order_value' => 150]);
        app(EcommerceCartService::class)->addItem($this->user, $this->variant()->id, 2, self::ZONE_A);   // 200

        $q = $this->quote();
        $this->assertTrue($q['placeable'], 'the seller\'s 150 replaces the marketplace 1000');
        $this->assertEquals(150, $q['groups'][0]['minimum_order']);

        DB::table('ecommerce_stores')->where('id', $this->seller->id)->update(['minimum_order_value' => 250]);
        $q = $this->quote();
        $this->assertFalse($q['placeable']);

        $code = null;
        try {
            app(EcommerceCheckoutService::class)->place($this->user, ['client_token' => 'tok-min', 'quote_token' => $q['quote_token'], 'payment_method' => 'cod', 'address' => 'x', 'lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
        } catch (EcommerceCheckoutException $e) {
            $code = $e->errorCode;
        }
        $this->assertSame('minimum_order', $code);
        $this->assertSame(0, DB::table('ecommerce_orders')->count());
    }

    public function test_no_minimum_means_nothing_is_blocked(): void
    {
        $this->twoSellerCart();
        $q = $this->quote();
        $this->assertTrue($q['placeable']);
        $this->assertNull($q['groups'][0]['minimum_order']);
    }

    // ------------------------------------------------------------------ delivery code

    public function test_with_the_code_off_the_courier_needs_no_code_and_the_customer_sees_none(): void
    {
        $this->set('ecommerce_delivery_code_enabled', '0');
        $sub = $this->packed('cod', 2);
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        $drop = $this->arriveAtDropoff($sub, $driver);

        $this->assertNull($sub->fresh()->delivery_code);
        $this->assertFalse((bool) ($drop->fresh()->pod_requirements['otp'] ?? false));
        $this->assertNull(app(EcommerceOrderPresenter::class)->order($sub->order->fresh())['sub_orders'][0]['delivery_code']);

        app(CourierStopService::class)->complete($driver, $drop->id, []);
        $this->assertSame('delivered', $sub->fresh()->status->value);
    }

    public function test_switching_the_code_off_after_placing_removes_it_from_the_courier_job(): void
    {
        $order = $this->place('cod', 2);   // placed while the code was on
        $sub = $order->subOrders[0];
        $this->assertNotNull($sub->fresh()->delivery_code);

        $this->set('ecommerce_delivery_code_enabled', '0');
        $orders = app(\Modules\Ecommerce\Services\EcommerceOrderService::class);
        $orders->confirm($sub->id, $this->seller->id);
        $orders->pack($sub->id, $this->seller->id);

        $drop = $this->courierJob($sub)->stops->firstWhere('type', 'dropoff');
        $this->assertFalse((bool) $drop->pod_requirements['otp'], 'the courier is not asked for a code');
        $this->assertNull(app(EcommerceOrderPresenter::class)->order($sub->order->fresh())['sub_orders'][0]['delivery_code'], 'the app does not show a code nobody asks for');
    }

    public function test_with_the_code_on_it_is_still_required(): void
    {
        $sub = $this->packed('cod', 2);
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        $drop = $this->arriveAtDropoff($sub, $driver);

        $this->assertNotNull($sub->fresh()->delivery_code);
        $this->assertTrue((bool) $drop->fresh()->pod_requirements['otp']);
        $this->expectException(\Modules\Courier\Exceptions\CourierException::class);
        app(CourierStopService::class)->complete($driver, $drop->id, []);
    }

    public function test_switching_the_code_on_later_gives_an_order_placed_without_one_a_code_the_customer_can_see(): void
    {
        $this->set('ecommerce_delivery_code_enabled', '0');
        $order = $this->place('cod', 2);
        $sub = $order->subOrders[0];
        $this->assertNull($sub->fresh()->delivery_code);

        $this->set('ecommerce_delivery_code_enabled', '1');
        $orders = app(\Modules\Ecommerce\Services\EcommerceOrderService::class);
        $orders->confirm($sub->id, $this->seller->id);
        $orders->pack($sub->id, $this->seller->id);

        $code = $sub->fresh()->delivery_code;
        $this->assertNotNull($code, 'saved, so the app can show it');
        $this->assertSame($code, $this->courierJob($sub)->stops->firstWhere('type', 'dropoff')->otp);
    }
}
