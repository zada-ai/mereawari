<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Exceptions\EcommerceCheckoutException;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceCustomerRiskService;

/**
 * Abuse guards: a customer who returns a lot has change-of-mind returns held for support; cash on delivery is limited for
 * new customers and paused after failed deliveries that were their own doing.
 */
class CustomerRiskTest extends EcommerceReturnTestCase
{
    private function setting(string $name, string $value): void
    {
        \App\Models\Setting::query()->updateOrCreate(['name' => $name], ['value' => $value]);
    }

    private function risk(): EcommerceCustomerRiskService
    {
        return app(EcommerceCustomerRiskService::class);
    }

    /** @return array<int, EcommerceSubOrder> */
    private function shares(int $n): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = $this->delivered();
        }

        return $out;
    }

    private function defect(EcommerceSubOrder $sub): EcommerceReturnRequest
    {
        return $this->returns()->request($this->user, $sub->id, $this->linesFor($sub, 1), 'defective', null, ['p.jpg'])['return'];
    }

    // ------------------------------------------------------------------ return rate

    public function test_the_rate_is_returns_over_recent_deliveries_and_flags_only_above_the_threshold(): void
    {
        $subs = $this->shares(5);
        $this->assertSame(0.0, $this->risk()->returnRisk($this->user->id)['rate']);

        $this->defect($subs[0]);
        $this->defect($subs[1]);
        $risk = $this->risk()->returnRisk($this->user->id);
        $this->assertSame([5, 2, 40.0, false], [$risk['deliveries'], $risk['returns'], $risk['rate'], $risk['flagged']], '40% is the threshold, not over it');

        $this->defect($subs[2]);
        $this->assertTrue($this->risk()->returnRisk($this->user->id)['flagged']);
    }

    public function test_too_few_deliveries_never_flag_and_withdrawn_returns_do_not_count(): void
    {
        $subs = $this->shares(4);
        foreach ([0, 1, 2] as $i) {
            $this->defect($subs[$i]);
        }
        $risk = $this->risk()->returnRisk($this->user->id);
        $this->assertSame(75.0, $risk['rate']);
        $this->assertFalse($risk['flagged'], 'four deliveries is too few to judge');

        $more = $this->delivered();
        $this->assertTrue($this->risk()->returnRisk($this->user->id)['flagged']);
        $r = EcommerceReturnRequest::query()->first();
        $this->returns()->cancel($this->user, $r->id);
        EcommerceReturnRequest::query()->where('status', 'approved')->get()->each(fn ($x) => $this->returns()->cancel($this->user, $x->id));
        $this->assertSame(0, $this->risk()->returnRisk($this->user->id)['returns']);
        $this->assertNotNull($more);
    }

    public function test_a_flagged_customers_change_of_mind_goes_to_support_but_a_defect_does_not(): void
    {
        $subs = $this->shares(6);
        foreach ([0, 1, 2] as $i) {
            $this->defect($subs[$i]);
        }
        $this->assertTrue($this->risk()->returnRisk($this->user->id)['flagged']);

        $plan = $this->returns()->quote($subs[3], $this->linesFor($subs[3], 1), 'changed_mind');
        $this->assertTrue($plan['support_review']);
        $this->assertFalse($this->returns()->quote($subs[3], $this->linesFor($subs[3], 1), 'defective')['support_review']);

        $mind = $this->returns()->request($this->user, $subs[3]->id, $this->linesFor($subs[3], 1), 'changed_mind', null, [])['return'];
        $this->assertSame('disputed', $mind->status->value);
        $this->assertSame('system', $mind->dispute_by);
        $this->assertNull($mind->decide_by, 'the seller is not asked and silence does not approve it');
        $this->assertSame(0, $this->returns()->processDue());
        $this->assertSame('approved', $this->defect($subs[4])->status->value);

        // Support can still approve it, which sends the pickup.
        $this->returns()->adminDecide($mind->id, 9, 'approve', null, 'Looks fine');
        $this->assertSame('approved', $mind->fresh()->status->value);
        $this->assertNotNull($mind->fresh()->courier_order_id);
    }

    public function test_the_customer_api_tells_the_app_when_support_will_review(): void
    {
        $subs = $this->shares(6);
        foreach ([0, 1, 2] as $i) {
            $this->defect($subs[$i]);
        }
        Sanctum::actingAs($this->user);
        $quote = $this->postJson("/api/v1/ecommerce/sub-orders/{$subs[3]->id}/returns/quote", ['reason' => 'changed_mind', 'items' => $this->linesFor($subs[3], 1)])->assertOk()->json('data');

        $this->assertTrue($quote['needs_support_review']);
        $this->assertFalse($quote['needs_seller_approval']);
    }

    public function test_the_rule_can_be_switched_off_and_the_open_returns_cap_applies(): void
    {
        $subs = $this->shares(6);
        foreach ([0, 1, 2] as $i) {
            $this->defect($subs[$i]);
        }
        $this->setting('ecommerce_return_abuse_enabled', '0');
        $this->assertFalse($this->risk()->returnRisk($this->user->id)['flagged']);
        $this->assertSame('requested', $this->returns()->request($this->user, $subs[3]->id, $this->linesFor($subs[3], 1), 'changed_mind', null, [])['return']->status->value);

        $this->setting('ecommerce_max_open_returns', '4');
        try {
            $this->returns()->request($this->user, $subs[4]->id, $this->linesFor($subs[4], 1), 'defective', null, ['p.jpg']);
            $this->fail('the fifth open return should be refused');
        } catch (EcommerceOrderException $e) {
            $this->assertSame('too_many_open_returns', $e->errorCode);
        }
    }

    public function test_the_admin_queue_shows_each_customers_rate(): void
    {
        $subs = $this->shares(5);
        foreach ([0, 1, 2] as $i) {
            $this->defect($subs[$i]);
        }
        $admin = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Admin']));
        Sanctum::actingAs($admin);
        $this->withoutMiddleware();

        $row = $this->getJson('/ecommerce/admin/returns/list')->assertOk()->json('data.0');
        $this->assertEquals(['deliveries' => 5, 'returns' => 3, 'rate' => 60.0, 'flagged' => true, 'days' => 90], $row['customer_risk']);
    }

    // ------------------------------------------------------------------ cash on delivery

    private function addBigCart(int $qty): void
    {
        app(EcommerceCartService::class)->addItem($this->user, $this->variant()->id, $qty, self::ZONE_A);
    }

    private function quoteAndPlace(string $method, int $qty = 1): array
    {
        $this->addBigCart($qty);
        $quote = app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);

        return [$quote, fn () => app(EcommerceCheckoutService::class)->place($this->user, [
            'client_token' => 'tok-'.bin2hex(random_bytes(5)), 'quote_token' => $quote['quote_token'], 'payment_method' => $method,
            'address' => 'x', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)];
    }

    public function test_a_new_customer_cannot_pay_cash_above_the_limit_but_can_pay_by_wallet(): void
    {
        $this->setting('ecommerce_cod_new_customer_limit', '150');
        [$quote, $place] = $this->quoteAndPlace('cod');

        $this->assertFalse($quote['cod']['available']);
        $this->assertSame('cod_limit', $quote['cod']['code']);
        try {
            $place();
            $this->fail('cash over the limit should be refused');
        } catch (EcommerceCheckoutException $e) {
            $this->assertSame('cod_not_available', $e->errorCode);
            $this->assertSame(422, $e->httpStatus);
            $this->assertFalse($e->quote['cod']['available']);
        }
        $this->assertSame(0, \Modules\Ecommerce\Models\EcommerceOrder::query()->count(), 'nothing was reserved or charged');
        $this->assertSame(0, (int) $this->variant()->fresh()->reserved_qty);
    }

    public function test_cash_is_allowed_up_to_the_limit_and_after_enough_delivered_orders(): void
    {
        $this->setting('ecommerce_cod_new_customer_limit', '5000');
        [, $place] = $this->quoteAndPlace('cod', 2);
        $this->assertSame('cod', $place()['order']->payment_method);

        $this->setting('ecommerce_cod_new_customer_limit', '50');
        $this->shares(3);   // three delivered orders: no longer a new customer
        $this->assertTrue($this->risk()->cod($this->user, 100000)['available']);
    }

    public function test_two_failed_deliveries_by_the_customer_pause_cash(): void
    {
        $subs = $this->shares(2);
        $this->setting('ecommerce_cod_new_customer_limit', '99999');
        $this->assertTrue($this->risk()->cod($this->user, 100)['available']);

        foreach ($subs as $s) {
            DB::table('ecommerce_sub_orders')->where('id', $s->id)->update(['delivery_fault' => 'customer', 'delivery_failed_at' => now()->subDays(3)]);
        }
        $cod = $this->risk()->cod($this->user, 100);
        $this->assertFalse($cod['available']);
        $this->assertSame('cod_blocked', $cod['code']);

        // After the pause window, cash is back.
        DB::table('ecommerce_sub_orders')->update(['delivery_failed_at' => now()->subDays(45)]);
        $this->assertTrue($this->risk()->cod($this->user, 100)['available']);

        // The platform's own fault never counts against a customer.
        DB::table('ecommerce_sub_orders')->update(['delivery_fault' => 'platform', 'delivery_failed_at' => now()->subDay()]);
        $this->assertTrue($this->risk()->cod($this->user, 100)['available']);
    }

    public function test_the_limits_can_be_switched_off(): void
    {
        $this->setting('ecommerce_cod_new_customer_limit', '10');
        $this->assertFalse($this->risk()->cod($this->user, 500)['available']);
        $this->setting('ecommerce_cod_limits_enabled', '0');
        $this->assertTrue($this->risk()->cod($this->user, 500)['available']);
    }

    public function test_the_checkout_api_carries_the_cash_answer(): void
    {
        $this->setting('ecommerce_cod_new_customer_limit', '150');
        $this->addBigCart(1);
        Sanctum::actingAs($this->user);

        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'])->assertOk()->json('data');
        $this->assertFalse($quote['cod']['available']);
        $this->assertNotEmpty($quote['cod']['reason']);
    }
}
