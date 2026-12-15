<?php

namespace Tests\Feature\Ecommerce;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Services\EcommerceDeliveryEstimateService;
use Modules\Ecommerce\Services\EcommerceOrderPresenter;
use Modules\Ecommerce\Services\EcommerceOrderService;
use Modules\Ecommerce\Services\EcommerceShipmentEstimator;
use Modules\Ecommerce\Support\EcommerceGeo;

/**
 * Q1: every package (one seller's share) tells the customer when it should arrive, the whole order says where its
 * packages are, and the order screen gets the fields the redesign needs.
 */
class ShipmentEstimateTest extends EcommerceReturnTestCase
{
    private function estimator(): EcommerceShipmentEstimator
    {
        return app(EcommerceShipmentEstimator::class);
    }

    private function orders(): EcommerceOrderService
    {
        return app(EcommerceOrderService::class);
    }

    /** Minutes the estimator should allow for [$packing] at this share's distance. */
    private function minutes(int $packing): int
    {
        $km = EcommerceGeo::distanceKm(12.90, 77.60, 12.97, 77.59) * 1.3;

        return app(EcommerceDeliveryEstimateService::class)->etaMinutes($packing, $km);
    }

    public function test_a_new_order_gets_an_estimate_from_the_confirm_window_packing_and_travel(): void
    {
        $order = $this->place('cod', 1);
        $sub = $order->subOrders[0]->fresh();

        $this->assertNotNull($sub->estimated_delivery_at);
        $this->assertEquals($sub->estimated_delivery_at, $sub->original_estimate_at, 'the first promise is kept');
        $expected = CarbonImmutable::instance($sub->created_at)->addMinutes(30 + $this->minutes(240));
        $this->assertEqualsWithDelta($expected->timestamp, $sub->estimated_delivery_at->timestamp, 5 * 60 + 1, 'confirm window + packing + travel, to the next 5 minutes');
        $this->assertSame(0, $sub->estimated_delivery_at->minute % 5);
        $this->assertTrue($sub->estimated_delivery_at->isFuture());
    }

    public function test_the_estimate_is_worked_out_again_as_the_package_moves(): void
    {
        $sub = $this->place('cod', 1)->subOrders[0];
        $first = $sub->fresh()->estimated_delivery_at;

        // The seller is quick: confirmed and packed within minutes, so the packing time no longer counts in full.
        $this->orders()->confirm($sub->id, $this->seller->id);
        DB::table('ecommerce_seller_ledger')->count();
        $afterConfirm = $sub->fresh()->estimated_delivery_at;
        $this->assertTrue($afterConfirm->lessThanOrEqualTo($first), 'confirming earlier than the confirm window cannot make it later');

        $this->orders()->pack($sub->id, $this->seller->id);
        $afterPack = $sub->fresh();
        $this->assertTrue($afterPack->estimated_delivery_at->lessThan($afterConfirm), 'packed: only the courier trip is left');
        $this->assertEqualsWithDelta(now()->addMinutes($this->minutes(0))->timestamp, $afterPack->estimated_delivery_at->timestamp, 5 * 60 + 5);
        $this->assertEquals($first, $afterPack->original_estimate_at, 'the original promise is still the first one');
    }

    public function test_a_small_move_is_not_told_but_a_big_one_is(): void
    {
        $sub = $this->place('cod', 1)->subOrders[0]->fresh();
        $at = CarbonImmutable::instance($sub->estimated_delivery_at);

        // Nothing changed, the estimate is worked out again: the same answer.
        $sub->status = $sub->status;
        $this->estimator()->apply($sub);
        $this->assertEquals($at->timestamp, $sub->estimated_delivery_at->timestamp);

        // A stored estimate 5 minutes away from the fresh one is kept (below the 10 minute shift).
        $fresh = $this->estimator()->estimate($sub);
        $sub->estimated_delivery_at = $fresh->subMinutes(5);
        $this->estimator()->apply($sub);
        $this->assertEquals($fresh->subMinutes(5)->timestamp, $sub->estimated_delivery_at->timestamp);

        // 20 minutes away: replaced, and the original is untouched.
        $original = $sub->original_estimate_at;
        $sub->estimated_delivery_at = $fresh->subMinutes(20);
        $this->estimator()->apply($sub);
        $this->assertEquals($fresh->timestamp, $sub->estimated_delivery_at->timestamp);
        $this->assertEquals($original, $sub->original_estimate_at);
    }

    public function test_a_package_that_is_over_has_no_estimate_and_a_cancelled_one_loses_it(): void
    {
        $delivered = $this->delivered();
        $this->assertNull($this->estimator()->shown($delivered->fresh()));
        $this->assertFalse($this->estimator()->runningLate($delivered->fresh()));

        $sub = $this->place('wallet', 1)->subOrders[0];
        $this->assertNotNull($sub->fresh()->estimated_delivery_at);
        $this->orders()->cancelByCustomer($sub->id, $this->user);
        $this->assertNull($sub->fresh()->estimated_delivery_at);
        $this->assertNull($this->estimator()->shown($sub->fresh()));
    }

    public function test_running_late_once_the_estimate_has_passed(): void
    {
        $sub = $this->packed('cod', 1);
        $this->assertFalse($this->estimator()->runningLate($sub->fresh()));

        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['estimated_delivery_at' => now()->subHour()]);
        $this->assertTrue($this->estimator()->runningLate($sub->fresh()));
    }

    public function test_without_coordinates_there_is_simply_no_estimate(): void
    {
        $sub = $this->place('cod', 1)->subOrders[0];
        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['estimated_delivery_at' => null, 'original_estimate_at' => null]);
        DB::table('ecommerce_stores')->where('id', $this->seller->id)->update(['latitude' => null]);

        $this->assertNull($this->estimator()->shown($sub->fresh()));
        $this->orders()->confirm($sub->id, $this->seller->id);   // moving on is never blocked
        $this->assertSame('seller_confirmed', $sub->fresh()->status->value);
        $this->assertNull($sub->fresh()->estimated_delivery_at);
    }

    public function test_an_older_package_without_a_stored_estimate_still_shows_one(): void
    {
        $sub = $this->place('cod', 1)->subOrders[0];
        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['estimated_delivery_at' => null, 'original_estimate_at' => null]);

        $this->assertNotNull($this->estimator()->shown($sub->fresh()));
    }

    // ------------------------------------------------------------------ the whole order

    /** Two packages: one delivered share and one new share on the same order. */
    private function twoPackages(): \Modules\Ecommerce\Models\EcommerceOrder
    {
        $delivered = $this->delivered();
        $order = $delivered->order;
        $second = $delivered->replicate();
        $second->sub_order_no = $delivered->sub_order_no.'-B';
        $second->status = 'placed';
        $second->delivered_at = null;
        $second->save();
        DB::table('ecommerce_sub_orders')->where('id', $second->id)->update(['ecommerce_order_id' => $order->id]);

        return $order->fresh(['subOrders']);
    }

    public function test_the_order_says_partly_delivered_and_counts_its_packages(): void
    {
        $order = $this->twoPackages();
        $summary = EcommerceOrderPresenter::summary($order);

        $this->assertSame('partially_delivered', $summary['status']);
        $this->assertSame('Partly delivered', $summary['label']);

        $data = app(EcommerceOrderPresenter::class)->order($order->load(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests']));
        $this->assertSame(['total' => 2, 'delivered' => 1, 'in_progress' => 1, 'cancelled' => 0], $data['shipments']);
        $moving = collect($data['sub_orders'])->firstWhere('status', 'placed');
        $this->assertSame($moving['estimated_delivery_at'], $data['estimated_delivery_at'], 'the order is complete when its last package is');
        $this->assertNull(collect($data['sub_orders'])->firstWhere('status', 'delivered')['estimated_delivery_at']);
    }

    public function test_a_cancelled_package_is_counted_apart_and_does_not_hold_the_order_back(): void
    {
        $order = $this->twoPackages();
        $second = $order->subOrders->firstWhere('status.value', 'placed');
        $this->orders()->cancelByCustomer($second->id, $this->user);
        $order = $order->fresh(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests']);

        $this->assertSame('delivered', EcommerceOrderPresenter::summary($order)['status'], 'what is still alive has arrived');
        $data = app(EcommerceOrderPresenter::class)->order($order);
        $this->assertSame(['total' => 1, 'delivered' => 1, 'in_progress' => 0, 'cancelled' => 1], $data['shipments']);
        $this->assertNull($data['estimated_delivery_at']);
    }

    public function test_all_cancelled_and_all_delivered_keep_their_statuses(): void
    {
        $this->assertSame('delivered', EcommerceOrderPresenter::summary($this->delivered()->order->fresh(['subOrders']))['status']);
        $sub = $this->place('wallet', 1)->subOrders[0];
        $this->orders()->cancelByCustomer($sub->id, $this->user);
        $this->assertSame('cancelled', EcommerceOrderPresenter::summary($sub->order->fresh(['subOrders']))['status']);
    }

    // ------------------------------------------------------------------ the order screen's fields

    public function test_the_order_api_carries_estimates_item_status_otp_return_date_and_the_payment(): void
    {
        $sub = $this->delivered();
        $second = $this->place('cod', 1)->subOrders[0];
        Sanctum::actingAs($this->user);

        $one = $this->getJson("/api/v1/ecommerce/orders/{$sub->ecommerce_order_id}")->assertOk()->json('data');
        $pkg = $one['sub_orders'][0];
        $this->assertTrue($pkg['otp_verified'], 'handed over against the customer\'s code');
        $this->assertNull($pkg['estimated_delivery_at']);
        $this->assertFalse($pkg['running_late']);
        $this->assertSame('delivered', $pkg['items'][0]['status']);
        $this->assertNotNull($pkg['return']['deadline'], 'the "return till" date');
        $this->assertSame(['method' => 'wallet', 'is_paid' => true], array_intersect_key($one['payment'], array_flip(['method', 'is_paid'])));
        $this->assertNull($one['payment']['reference'], 'a wallet payment has no gateway reference');

        $moving = $this->getJson("/api/v1/ecommerce/orders/{$second->ecommerce_order_id}")->assertOk()->json('data');
        $this->assertNotNull($moving['estimated_delivery_at']);
        $this->assertSame('placed', $moving['sub_orders'][0]['items'][0]['status']);
        $this->assertFalse($moving['sub_orders'][0]['otp_verified']);
    }

    public function test_an_online_payment_shows_its_gateway_and_reference(): void
    {
        Schema::table('payments', function ($t) {
            $t->string('gateway')->nullable();
            $t->string('gateway_reference')->nullable();
            $t->string('gateway_order_id')->nullable();
        });
        $order = $this->place('cod', 1);
        DB::table('ecommerce_orders')->where('id', $order->id)->update(['payment_method' => 'online', 'is_paid' => true, 'paid_at' => now()]);
        DB::table('payments')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->user->id, 'amount' => 100, 'payment_for' => 'ecommerce', 'status' => 'paid', 'ecommerce_order_id' => $order->id, 'is_paid' => true, 'gateway' => 'stripe', 'gateway_reference' => 'pi_123', 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($this->user);

        $payment = $this->getJson("/api/v1/ecommerce/orders/{$order->id}")->assertOk()->json('data.payment');
        $this->assertSame(['online', true, 'stripe', 'pi_123'], [$payment['method'], $payment['is_paid'], $payment['gateway'], $payment['reference']]);
    }

    // ------------------------------------------------------------------ the checkout tells the same thing

    private function quoteNow(): array
    {
        return app(\Modules\Ecommerce\Services\EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
    }

    public function test_the_checkout_quote_tells_each_package_when_and_the_order_when_its_last_one_arrives(): void
    {
        $second = $this->makeSeller('Far', self::ZONE_A, ['latitude' => 13.30, 'longitude' => 77.95, 'preparation_time_mins' => 600]);
        $this->liveProduct($second, \Modules\Ecommerce\Models\EcommerceCategory::query()->value('id'), 'Mug', 50, ['One' => 10]);
        $cart = app(\Modules\Ecommerce\Services\EcommerceCartService::class);
        $cart->addItem($this->user, \Modules\Ecommerce\Models\EcommerceProductVariant::query()->where('sku', 'like', 'TEE%')->value('id'), 1, self::ZONE_A);
        $cart->addItem($this->user, \Modules\Ecommerce\Models\EcommerceProductVariant::query()->where('sku', 'like', 'MUG%')->value('id'), 1, self::ZONE_A);

        $q = $this->quoteNow();
        $byName = collect($q['groups'])->keyBy(fn ($g) => $g['seller']['name']);

        $this->assertSame(2, $q['shipments']['count']);
        $this->assertGreaterThan(strtotime($byName['One']['estimated_delivery_at']), strtotime($byName['Far']['estimated_delivery_at']), 'a far seller with a long packing time arrives later');
        $this->assertSame($byName['Far']['estimated_delivery_at'], $q['shipments']['estimated_delivery_at'], 'the order is complete when the last package is');
        $this->assertGreaterThan($byName['One']['eta_mins'], $byName['Far']['eta_mins']);
    }

    public function test_what_checkout_promised_is_what_the_placed_package_shows(): void
    {
        app(\Modules\Ecommerce\Services\EcommerceCartService::class)->addItem($this->user, \Modules\Ecommerce\Models\EcommerceProductVariant::query()->where('sku', 'like', 'TEE%')->value('id'), 1, self::ZONE_A);
        $quote = $this->quoteNow();
        $told = $quote['groups'][0]['estimated_delivery_at'];

        $order = app(\Modules\Ecommerce\Services\EcommerceCheckoutService::class)->place($this->user, [
            'client_token' => 'tok-consistent', 'quote_token' => $quote['quote_token'], 'payment_method' => 'cod',
            'address' => '12 MG Road', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];

        $this->assertEqualsWithDelta(strtotime($told), $order->subOrders[0]->fresh()->estimated_delivery_at->timestamp, 5 * 60, 'the same sum: the day told before paying is the day shown after');
    }

    public function test_the_quote_without_coordinates_for_a_seller_tells_no_time_and_still_prices(): void
    {
        DB::table('ecommerce_stores')->where('id', $this->seller->id)->update(['latitude' => null]);
        app(\Modules\Ecommerce\Services\EcommerceCartService::class)->addItem($this->user, \Modules\Ecommerce\Models\EcommerceProductVariant::query()->where('sku', 'like', 'TEE%')->value('id'), 1, self::ZONE_A);

        $q = $this->quoteNow();
        $this->assertNull($q['groups'][0]['estimated_delivery_at']);
        $this->assertNull($q['groups'][0]['eta_mins']);
        $this->assertNull($q['shipments']['estimated_delivery_at']);
    }
}
