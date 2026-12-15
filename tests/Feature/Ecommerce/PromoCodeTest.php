<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Exceptions\EcommerceCheckoutException;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommercePromoCode;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceOrderService;
use Modules\Ecommerce\Services\EcommerceSellerLedgerService;

/**
 * B3: promo codes like Food's. The seller bears the discount, commission stays on the full price, a code works by its
 * scope and limits, returns hand back only what was paid, and a failed order does not burn a one-per-customer code.
 */
class PromoCodeTest extends EcommerceReturnTestCase
{
    private function promo(array $o = []): EcommercePromoCode
    {
        return EcommercePromoCode::query()->create($o + ['code' => 'SAVE'.random_int(100, 999), 'type' => 'percentage', 'value' => 10]);
    }

    private function quote(?string $code = null): array
    {
        return app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A, $code);
    }

    /** Tee 100 x2 (200) from the first seller, Mug 50 x1 from a second one. */
    private function twoSellerCart(): \Modules\Ecommerce\Models\EcommerceStore
    {
        $second = $this->makeSeller('Two', self::ZONE_A, ['latitude' => 11.5, 'longitude' => 77.6]);
        $this->liveProduct($second, EcommerceCategory::query()->value('id'), 'Mug', 50, ['One' => 10]);
        $cart = app(EcommerceCartService::class);
        $cart->addItem($this->user, EcommerceProductVariant::query()->where('sku', 'like', 'TEE%')->value('id'), 2, self::ZONE_A);
        $cart->addItem($this->user, EcommerceProductVariant::query()->where('sku', 'like', 'MUG%')->value('id'), 1, self::ZONE_A);

        return $second;
    }

    private function oneSellerCart(int $tees = 2): void
    {
        app(EcommerceCartService::class)->addItem($this->user, EcommerceProductVariant::query()->where('sku', 'like', 'TEE%')->value('id'), $tees, self::ZONE_A);
    }

    private function fund(): void
    {
        DB::table('user_wallet')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->user->id, 'amount_balance' => 5000, 'amount_added' => 5000, 'amount_spent' => 0]);
    }

    private function placeWith(?string $code, string $method = 'wallet'): EcommerceOrder
    {
        $quote = $this->quote($code);

        return app(EcommerceCheckoutService::class)->place($this->user, [
            'client_token' => 'tok-'.bin2hex(random_bytes(6)), 'quote_token' => $quote['quote_token'], 'payment_method' => $method,
            'address' => '12 MG Road', 'lat' => 12.97, 'lng' => 77.59, 'promo_code' => $code,
        ], self::ZONE_A)['order'];
    }

    // ------------------------------------------------------------------ the discount and whose money it is

    public function test_the_seller_bears_the_discount_and_commission_stays_on_the_full_price(): void
    {
        $this->oneSellerCart();
        $plain = $this->quote();
        $p = $this->promo(['code' => 'TEN', 'value' => 10]);   // 10% of 200 = 20
        $q = $this->quote('ten');   // case-insensitive

        $g = $q['groups'][0];
        $this->assertTrue($q['promo']['applied']);
        $this->assertEquals(20, $g['discount_total']);
        $this->assertEquals(20, $q['totals']['discount_total']);
        $this->assertEquals(round($plain['groups'][0]['total'] - 20, 2), $g['total']);
        $this->assertEquals($plain['groups'][0]['commission_amount'], $g['commission_amount'], 'commission is on the full price');
        $this->assertEquals(round($plain['groups'][0]['seller_net'] - 20, 2), $g['seller_net'], 'the seller\'s money pays for it');
        $this->assertEquals($plain['totals']['grand_total'] - 20, $q['totals']['grand_total']);
        $this->assertNotSame($plain['quote_token'], $q['quote_token']);
        $this->assertArrayNotHasKey('_promo', $this->presentedPromo($q));
        $this->assertNotNull($p);
    }

    private function presentedPromo(array $quote): array
    {
        return app(EcommerceCheckoutQuoteService::class)->present($quote)['promo'];
    }

    public function test_a_flat_code_a_cap_and_a_code_bigger_than_the_basket(): void
    {
        $this->oneSellerCart();   // 200
        $this->promo(['code' => 'FLAT50', 'type' => 'flat', 'value' => 50]);
        $this->promo(['code' => 'CAPPED', 'type' => 'percentage', 'value' => 50, 'max_discount_amount' => 30]);
        $this->promo(['code' => 'HUGE', 'type' => 'flat', 'value' => 5000]);

        $this->assertEquals(50, $this->quote('FLAT50')['totals']['discount_total']);
        $this->assertEquals(30, $this->quote('CAPPED')['totals']['discount_total']);
        $this->assertEquals(180, $this->quote('HUGE')['totals']['discount_total'], 'never more than the seller keeps after the 10% commission');
        $this->assertGreaterThanOrEqual(0, $this->quote('HUGE')['groups'][0]['seller_net']);
    }

    public function test_a_code_for_one_seller_leaves_the_other_alone_and_a_marketplace_code_is_split_by_value(): void
    {
        $second = $this->twoSellerCart();
        $this->promo(['code' => 'ONLYTWO', 'type' => 'percentage', 'value' => 20, 'ecommerce_store_id' => $second->id]);
        $q = $this->quote('ONLYTWO');
        $byId = collect($q['groups'])->keyBy(fn ($g) => $g['seller']['id']);
        $this->assertEquals(0, $byId[$this->seller->id]['discount_total']);
        $this->assertEquals(10, $byId[$second->id]['discount_total'], '20% of the Mug (50)');

        $this->promo(['code' => 'ALL', 'type' => 'flat', 'value' => 25]);
        $q = $this->quote('ALL');
        $byId = collect($q['groups'])->keyBy(fn ($g) => $g['seller']['id']);
        $this->assertEquals(25, $q['totals']['discount_total']);
        $this->assertEquals(20, $byId[$this->seller->id]['discount_total'], '200 : 50 of 25');
        $this->assertEquals(5, $byId[$second->id]['discount_total']);
        $this->assertEquals(25, round($byId->sum('discount_total'), 2));
    }

    public function test_an_odd_split_still_adds_up_to_the_paisa(): void
    {
        $this->twoSellerCart();
        $this->promo(['code' => 'ODD', 'type' => 'flat', 'value' => 10.01]);
        $q = $this->quote('ODD');
        $this->assertEquals(10.01, round(array_sum(array_column($q['groups'], 'discount_total')), 2));
        $this->assertEquals(10.01, $q['totals']['discount_total']);
    }

    public function test_two_halves_of_half_a_paisa_do_not_become_two_paise(): void
    {
        $this->twoSellerCart();
        app(EcommerceCartService::class)->addItem($this->user, EcommerceProductVariant::query()->where('sku', 'like', 'MUG%')->value('id'), 3, self::ZONE_A);   // Mug x4 = 200, as the Tees
        $this->promo(['code' => 'PENNY', 'type' => 'flat', 'value' => 0.01]);

        $this->assertEquals(0.01, $this->quote('PENNY')['totals']['discount_total']);
    }

    public function test_a_discount_split_three_ways_still_adds_up_to_the_whole(): void
    {
        $this->twoSellerCart();
        app(EcommerceCartService::class)->addItem($this->user, EcommerceProductVariant::query()->where('sku', 'like', 'MUG%')->value('id'), 3, self::ZONE_A);   // Mug x4 = 200
        $sock = $this->liveProduct($this->seller, EcommerceCategory::query()->value('id'), 'Sock', 100, ['One' => 9]);
        app(EcommerceCartService::class)->addItem($this->user, $sock->variants->first()->id, 2, self::ZONE_A);   // 200: three lines of 200
        $this->promo(['code' => 'TENNER', 'type' => 'flat', 'value' => 10]);

        $q = $this->quote('TENNER');
        $this->assertEquals(10, $q['totals']['discount_total'], '3.33 x 3 would lose a paisa');
        $this->assertEquals(10, round(array_sum(array_column($q['groups'], 'discount_total')), 2));
    }

    public function test_product_and_category_scope_whole_basket_or_items_only(): void
    {
        $this->twoSellerCart();
        $mug = \Modules\Ecommerce\Models\EcommerceProduct::query()->where('name', 'Mug')->first();
        $tee = \Modules\Ecommerce\Models\EcommerceProduct::query()->where('name', 'Tee')->first();

        $items = $this->promo(['code' => 'MUGS', 'type' => 'percentage', 'value' => 50, 'discount_target' => 'items']);
        $items->products()->attach($mug->id);
        $this->assertEquals(25, $this->quote('MUGS')['totals']['discount_total'], 'half of the Mug only');

        $order = $this->promo(['code' => 'WITHMUG', 'type' => 'percentage', 'value' => 10, 'discount_target' => 'order']);
        $order->products()->attach($mug->id);
        $this->assertEquals(25, $this->quote('WITHMUG')['totals']['discount_total'], '10% of the whole basket (250), as the basket holds a Mug');

        // A parent category covers its sub-categories.
        $parent = EcommerceCategory::query()->create(['name' => 'Everything']);
        EcommerceCategory::query()->whereKey($tee->ecommerce_category_id)->update(['parent_id' => $parent->id]);
        $cat = $this->promo(['code' => 'CAT', 'type' => 'percentage', 'value' => 10, 'discount_target' => 'items']);
        $cat->categories()->attach($parent->id);
        $this->assertEquals(25, $this->quote('CAT')['totals']['discount_total'], 'Tees and Mug are both under that category (10% of 250)');

        $none = $this->promo(['code' => 'OTHERCAT', 'type' => 'percentage', 'value' => 10, 'discount_target' => 'items']);
        $none->categories()->attach(EcommerceCategory::query()->create(['name' => 'Garden'])->id);
        $this->assertFalse($this->quote('OTHERCAT')['promo']['applied']);

        $other = $this->promo(['code' => 'NOMATCH', 'type' => 'percentage', 'value' => 10]);
        $other->products()->attach($this->liveProduct($this->seller, $tee->ecommerce_category_id, 'Sock', 10, ['One' => 5])->id);
        $r = $this->quote('NOMATCH');
        $this->assertFalse($r['promo']['applied']);
        $this->assertStringContainsString('not valid for the items', $r['promo']['error']);
    }

    // ------------------------------------------------------------------ eligibility

    public function test_a_code_that_cannot_be_used_leaves_prices_alone_and_says_why(): void
    {
        $this->oneSellerCart();
        $plain = $this->quote();
        $this->promo(['code' => 'BIG', 'min_order_value' => 500]);
        $this->promo(['code' => 'OFF', 'active' => false]);
        $this->promo(['code' => 'LATER', 'starts_at' => now()->addDay()]);
        $this->promo(['code' => 'GONE', 'ends_at' => now()->subDay()]);
        $this->promo(['code' => 'SELLERX', 'ecommerce_store_id' => $this->makeSeller('Elsewhere', self::ZONE_A)->id]);

        foreach (['BIG' => 'Add 300.00 more', 'OFF' => 'Invalid or expired', 'LATER' => 'Invalid or expired', 'GONE' => 'Invalid or expired', 'NOPE' => 'Invalid or expired', 'SELLERX' => 'not valid for the sellers'] as $code => $why) {
            $q = $this->quote($code);
            $this->assertFalse($q['promo']['applied'], $code);
            $this->assertStringContainsString($why, $q['promo']['error'], $code);
            $this->assertEquals($plain['totals']['grand_total'], $q['totals']['grand_total'], $code);
            $this->assertEquals(0, $q['totals']['discount_total']);
        }
        $this->assertNull($this->quote()['promo'], 'no code, no promo block');
    }

    public function test_per_customer_and_total_limits(): void
    {
        $this->fund();
        $this->oneSellerCart();
        $this->promo(['code' => 'ONCE', 'per_user_limit' => 1]);
        $this->placeWith('ONCE');
        $this->oneSellerCart();
        $q = $this->quote('ONCE');
        $this->assertFalse($q['promo']['applied']);
        $this->assertStringContainsString('already used', $q['promo']['error']);

        $this->promo(['code' => 'LAST', 'per_user_limit' => 5, 'total_uses_limit' => 1]);
        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        \Modules\Ecommerce\Models\EcommercePromoCodeUsage::query()->create(['ecommerce_promo_code_id' => EcommercePromoCode::where('code', 'LAST')->value('id'), 'user_id' => $other->id, 'ecommerce_order_id' => (string) \Illuminate\Support\Str::uuid(), 'discount_applied' => 5]);
        $this->assertStringContainsString('usage limit', $this->quote('LAST')['promo']['error']);
    }

    // ------------------------------------------------------------------ placing

    public function test_the_order_carries_the_code_the_discount_and_one_recorded_use(): void
    {
        $this->fund();
        $this->oneSellerCart();
        $p = $this->promo(['code' => 'TEN', 'value' => 10]);
        $plain = $this->quote();
        $order = $this->placeWith('TEN');
        $sub = $order->subOrders[0];

        $this->assertSame($p->id, (int) $order->promo_code_id);
        $this->assertSame('TEN', $order->promo_code);
        $this->assertEquals(20, $order->discount_total);
        $this->assertEquals(20, $sub->discount_total);
        $this->assertEquals(20, $sub->items->sum('discount_amount'));
        $this->assertEquals($plain['totals']['grand_total'] - 20, $order->grand_total);
        $this->assertEquals(5000 - $order->grand_total, $this->wallet());
        $this->assertEquals($sub->total, $order->grand_total);
        $this->assertSame(1, DB::table('ecommerce_promo_code_usages')->where('ecommerce_order_id', $order->id)->count());
        $this->assertEquals(20, DB::table('ecommerce_promo_code_usages')->value('discount_applied'));
        $this->assertEquals(round($plain['groups'][0]['seller_net'] - 20, 2), $sub->seller_net);
    }

    public function test_placing_with_a_code_that_does_not_work_is_refused_and_nothing_is_left_behind(): void
    {
        $this->fund();
        $this->oneSellerCart();
        $this->promo(['code' => 'BIG', 'min_order_value' => 500]);
        $stock = $this->stock('TEE%');
        $token = $this->quote()['quote_token'];

        try {
            app(EcommerceCheckoutService::class)->place($this->user, ['client_token' => 'tok-x1', 'quote_token' => $token, 'payment_method' => 'wallet', 'address' => 'x', 'lat' => 12.97, 'lng' => 77.59, 'promo_code' => 'BIG'], self::ZONE_A);
            $this->fail('should be refused');
        } catch (EcommerceCheckoutException $e) {
            $this->assertSame('promo_invalid', $e->errorCode);
            $this->assertStringContainsString('300.00', $e->getMessage());
        }
        $this->assertSame(0, DB::table('ecommerce_orders')->count());
        $this->assertEquals(5000.0, $this->wallet());
        $this->assertSame($stock, $this->stock('TEE%'));
    }

    public function test_a_quote_seen_without_the_code_cannot_be_used_with_it(): void
    {
        $this->fund();
        $this->oneSellerCart();
        $this->promo(['code' => 'TEN']);
        $token = $this->quote()['quote_token'];

        try {
            app(EcommerceCheckoutService::class)->place($this->user, ['client_token' => 'tok-x2', 'quote_token' => $token, 'payment_method' => 'wallet', 'address' => 'x', 'lat' => 12.97, 'lng' => 77.59, 'promo_code' => 'TEN'], self::ZONE_A);
            $this->fail('the price changed');
        } catch (EcommerceCheckoutException $e) {
            $this->assertSame('quote_changed', $e->errorCode);
        }
        $this->assertSame(0, DB::table('ecommerce_promo_code_usages')->count());
    }

    public function test_the_last_use_cannot_be_taken_twice_even_after_both_saw_the_discount(): void
    {
        $this->fund();
        $this->oneSellerCart();
        $p = $this->promo(['code' => 'ONE', 'total_uses_limit' => 1, 'per_user_limit' => 5]);
        $token = $this->quote('ONE')['quote_token'];
        // Someone else takes the only use between the quote and the placement.
        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        \Modules\Ecommerce\Models\EcommercePromoCodeUsage::query()->create(['ecommerce_promo_code_id' => $p->id, 'user_id' => $other->id, 'ecommerce_order_id' => (string) \Illuminate\Support\Str::uuid(), 'discount_applied' => 1]);

        $this->expectException(EcommerceCheckoutException::class);
        try {
            app(EcommerceCheckoutService::class)->place($this->user, ['client_token' => 'tok-x3', 'quote_token' => $token, 'payment_method' => 'wallet', 'address' => 'x', 'lat' => 12.97, 'lng' => 77.59, 'promo_code' => 'ONE'], self::ZONE_A);
        } finally {
            $this->assertSame(0, DB::table('ecommerce_orders')->count());
        }
    }

    public function test_a_redeem_that_loses_the_race_rolls_the_whole_order_back(): void
    {
        $this->fund();
        $this->oneSellerCart();
        $p = $this->promo(['code' => 'RACE', 'total_uses_limit' => 1]);
        $order = EcommerceOrder::query()->create(['order_no' => 'EC1', 'user_id' => $this->user->id, 'client_token' => 't', 'delivery_address' => 'x', 'payment_method' => 'wallet']);
        app(\Modules\Ecommerce\Services\EcommercePromoService::class)->redeem($p, $order, 5);

        $order2 = EcommerceOrder::query()->create(['order_no' => 'EC2', 'user_id' => $this->user->id + 1, 'client_token' => 't2', 'delivery_address' => 'x', 'payment_method' => 'wallet']);
        $this->expectException(ValidationException::class);
        app(\Modules\Ecommerce\Services\EcommercePromoService::class)->redeem($p, $order2, 5);
    }

    // ------------------------------------------------------------------ cancelling

    public function test_a_cancelled_order_gives_the_use_back_but_a_live_part_keeps_it(): void
    {
        $this->fund();
        $second = $this->twoSellerCart();
        $this->promo(['code' => 'ALL', 'type' => 'flat', 'value' => 25, 'per_user_limit' => 1]);
        $order = $this->placeWith('ALL');
        $orders = app(EcommerceOrderService::class);
        $subs = $order->subOrders->keyBy('ecommerce_store_id');

        $orders->cancelByCustomer($subs[$this->seller->id]->id, $this->user);
        $this->assertSame(1, DB::table('ecommerce_promo_code_usages')->count(), 'the other seller\'s part is still alive');

        $orders->cancelByCustomer($subs[$second->id]->id, $this->user);
        $this->assertSame(0, DB::table('ecommerce_promo_code_usages')->count(), 'nothing will be delivered: the code is free again');
        $this->oneSellerCart();
        $this->assertTrue($this->quote('ALL')['promo']['applied']);
    }

    public function test_an_online_order_never_paid_gives_the_code_back_when_it_expires(): void
    {
        $this->oneSellerCart();
        $this->promo(['code' => 'TEN']);
        $order = $this->placeWith('TEN', 'online');
        $this->assertSame(1, DB::table('ecommerce_promo_code_usages')->count());

        DB::table('ecommerce_orders')->where('id', $order->id)->update(['payment_expires_at' => now()->subMinute()]);
        $this->orders()->expireUnpaid();

        $this->assertSame('expired', $order->subOrders[0]->fresh()->status->value);
        $this->assertSame(0, DB::table('ecommerce_promo_code_usages')->count());
    }

    public function test_the_cancellation_fee_is_on_what_was_paid_for_not_the_list_price(): void
    {
        $this->fund();
        $this->oneSellerCart();
        $this->promo(['code' => 'HALF', 'type' => 'percentage', 'value' => 50]);   // 100 off 200 (limited to 90% after commission, so 100 is fine)
        $order = $this->placeWith('HALF');
        $sub = $order->subOrders[0];
        $this->orders()->confirm($sub->id, $this->seller->id);
        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['confirmed_at' => now()->subMinutes(10)]);

        $q = app(\Modules\Ecommerce\Services\EcommerceCancellationService::class)->quote($sub->fresh());
        $this->assertEquals(round(100 * 0.08, 2), $q['fee'], '8% of the 100 actually paid for the items');
    }

    private function orders(): EcommerceOrderService
    {
        return app(EcommerceOrderService::class);
    }

    // ------------------------------------------------------------------ delivery, returns

    public function test_the_seller_is_paid_net_of_the_discount_and_a_full_return_nets_to_zero(): void
    {
        $this->fund();
        $this->oneSellerCart();
        $this->promo(['code' => 'TEN', 'value' => 10]);
        $order = $this->placeWith('TEN');
        $sub = $this->deliver($order->subOrders[0]);

        $credited = (float) DB::table('ecommerce_seller_ledger')->where('ecommerce_sub_order_id', $sub->id)->sum('amount');
        $this->assertEquals($sub->seller_net, $credited, 'the ledger credit is the seller\'s net after the discount');
        $before = $this->wallet();

        $r = $this->received($sub, $this->linesFor($sub, 2), 'defective');
        $this->returns()->sellerAccept($r->id, $this->seller->id, false);

        $fresh = $r->fresh();
        $itemsPaid = 200 - 20;
        $this->assertEquals($itemsPaid, $fresh->items_refund, 'the customer gets back what they paid for the items, not the list price');
        $expected = round($itemsPaid + $sub->tax_total + $sub->handling_fee + $sub->shipping_fee, 2);
        $this->assertEqualsWithDelta($expected, $fresh->refund_amount, 0.02);
        $this->assertEqualsWithDelta($before + $fresh->refund_amount, $this->wallet(), 0.02);
        $this->assertEquals($fresh->items_refund + $sub->handling_fee - $fresh->commission_reversed, $fresh->seller_debit);
        $ledger = app(EcommerceSellerLedgerService::class)->summary($this->seller->id);
        $this->assertEqualsWithDelta(0, $ledger['balance'] + (float) $fresh->seller_shipping_debit, 0.02, 'a whole-order return takes back exactly what the seller was credited');
    }

    public function test_a_part_return_takes_its_share_of_the_discount(): void
    {
        $this->fund();
        $this->oneSellerCart(3);   // 300
        $this->promo(['code' => 'THIRTY', 'type' => 'flat', 'value' => 30]);
        $sub = $this->deliver($this->placeWith('THIRTY')->subOrders[0]);

        $a = $this->received($sub, $this->linesFor($sub, 1), 'defective');
        $this->assertEquals(90, $a->fresh()->items_refund, 'one unit: 100 less a third of the 30');
        $this->returns()->sellerAccept($a->id, $this->seller->id, false);
        $b = $this->received($sub->fresh(), $this->linesFor($sub, 2), 'defective');
        $this->assertEquals(180, $b->fresh()->items_refund, 'the last two units take the rest of the discount: 200 less 20');
        $this->assertEquals(270, $a->fresh()->items_refund + $b->fresh()->items_refund, 'all three: 300 less the whole 30');
    }

    private function deliver($sub)
    {
        $this->orders()->confirm($sub->id, $this->seller->id);
        $this->orders()->pack($sub->id, $this->seller->id);
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub->fresh(), $driver);
        $drop = $this->arriveAtDropoff($sub, $driver);
        app(\Modules\Courier\Services\CourierStopService::class)->complete($driver, $drop->id, [['type' => 'otp', 'value' => $sub->fresh()->delivery_code]]);

        return $sub->fresh(['items']);
    }

    // ------------------------------------------------------------------ books and API

    public function test_the_books_show_the_discount(): void
    {
        $this->fund();
        $this->oneSellerCart();
        $this->promo(['code' => 'TEN', 'value' => 10]);
        $sub = $this->deliver($this->placeWith('TEN')->subOrders[0]);

        $reports = app(\Modules\Ecommerce\Services\EcommerceReportService::class);
        $this->assertEquals(20, $reports->build('orders', null, null)['rows'][0]['discount']);
        $this->assertEquals(20, $reports->build('finance', null, null)['rows'][0]['discount']);
        $inv = app(\Modules\Ecommerce\Services\EcommerceOrderInvoicePresenter::class)->build($sub->order->fresh(), 'customer');
        $this->assertEquals(20, $inv['totals']['discount']);
        $this->assertSame('TEN', $inv['totals']['promo_code']);
        $this->assertEquals($sub->order->fresh()->grand_total, $inv['totals']['total']);
        $this->assertEquals(round($inv['totals']['items'] + $inv['totals']['tax'] + $inv['totals']['shipping'] + $inv['totals']['handling'] + $inv['totals']['platform_fee'] - $inv['totals']['discount'], 2), $inv['totals']['total']);
    }

    public function test_the_customer_api_lists_codes_quotes_with_one_and_places_with_it(): void
    {
        $this->fund();
        $this->oneSellerCart();
        $this->promo(['code' => 'TEN', 'title' => '10% off', 'value' => 10]);
        $this->promo(['code' => 'BIG', 'min_order_value' => 900]);
        Sanctum::actingAs($this->user);
        $h = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];

        $list = collect($this->getJson('/api/v1/ecommerce/checkout/promos', $h)->assertOk()->json('data'))->keyBy('code');
        $this->assertTrue($list['TEN']['eligible']);
        $this->assertEquals(20, $list['TEN']['estimated_discount']);
        $this->assertFalse($list['BIG']['eligible']);
        $this->assertStringContainsString('more to use this code', $list['BIG']['reason']);

        $q = $this->getJson('/api/v1/ecommerce/checkout/quote?promo_code=ten', $h)->assertOk()->json('data');
        $this->assertTrue($q['promo']['applied']);
        $this->assertEquals(20, $q['totals']['discount_total']);
        $this->assertArrayNotHasKey('_promo', $q['promo']);

        $placed = $this->postJson('/api/v1/ecommerce/checkout', [
            'client_token' => 'tok-api-promo-1', 'quote_token' => $q['quote_token'], 'payment_method' => 'wallet', 'address' => '12 MG Road', 'promo_code' => 'ten',
        ] + [], $h)->assertCreated()->json('data');
        $this->assertSame('TEN', $placed['promo_code']);
        $this->assertEquals(20, $placed['discount_total']);
        $this->assertEquals(20, $placed['sub_orders'][0]['discount_total']);

        $this->oneSellerCart();
        $bad = $this->getJson('/api/v1/ecommerce/checkout/quote?promo_code=BIG', $h)->assertOk()->json('data');
        $this->assertFalse($bad['promo']['applied']);
        $this->postJson('/api/v1/ecommerce/checkout', ['client_token' => 'tok-api-promo-2', 'quote_token' => $bad['quote_token'], 'payment_method' => 'wallet', 'address' => 'x', 'promo_code' => 'BIG'], $h)
            ->assertStatus(422)->assertJsonPath('error_code', 'promo_invalid');
    }

    // ------------------------------------------------------------------ offers badge

    public function test_a_seller_shows_an_offer_only_for_its_own_running_code_marked_as_an_offer(): void
    {
        $headers = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];
        $this->assertNull($this->getJson("/api/v1/ecommerce/sellers/{$this->seller->id}", $headers)->assertOk()->json('data.offer'));

        $this->promo(['code' => 'GLOBAL', 'show_as_offer' => true, 'title' => 'marketplace-wide is not a seller offer']);
        $this->promo(['code' => 'HIDDEN', 'ecommerce_store_id' => $this->seller->id, 'show_as_offer' => false]);
        $this->promo(['code' => 'OLDOFFER', 'ecommerce_store_id' => $this->seller->id, 'show_as_offer' => true, 'ends_at' => now()->subDay()]);
        $this->promo(['code' => 'OTHERS', 'ecommerce_store_id' => $this->makeSeller('Elsewhere', self::ZONE_A)->id, 'show_as_offer' => true]);
        $this->assertNull($this->getJson("/api/v1/ecommerce/sellers/{$this->seller->id}", $headers)->json('data.offer'));

        $this->promo(['code' => 'DEAL', 'ecommerce_store_id' => $this->seller->id, 'show_as_offer' => true, 'title' => '10% off above 500']);
        $offer = $this->getJson("/api/v1/ecommerce/sellers/{$this->seller->id}", $headers)->json('data.offer');
        $this->assertSame(['code' => 'DEAL', 'text' => '10% off above 500'], $offer);

        $productId = \Modules\Ecommerce\Models\EcommerceProduct::query()->where('ecommerce_store_id', $this->seller->id)->value('id');
        $this->assertSame('DEAL', $this->getJson("/api/v1/ecommerce/products/{$productId}", $headers)->assertOk()->json('data.seller.offer.code'));
    }
}
