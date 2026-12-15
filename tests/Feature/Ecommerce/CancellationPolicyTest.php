<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Services\CourierPoolService;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceCancellationService;
use Modules\Ecommerce\Services\EcommerceOrderService;

/**
 * B2: what a customer pays to cancel, by how far the share has got (the Food/Grocery policy shape): free windows, a fee
 * by stage, how much delivery charge comes back, a payment to the courier already on the way. Money ties out.
 */
class CancellationPolicyTest extends EcommerceReturnTestCase
{
    private function adminWith(array $slugs): void
    {
        $this->app->instance('access', new class($slugs)
        {
            public function __construct(private array $slugs)
            {
            }

            public function hasPermissions(array $permissions, $requireAll = false): bool
            {
                return array_intersect($permissions, $this->slugs) !== [];
            }

            public function __call($name, $arguments)
            {
                return false;
            }
        });
        Sanctum::actingAs(\App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Staff'])));
    }

    private function orders(): EcommerceOrderService
    {
        return app(EcommerceOrderService::class);
    }

    private function quote(EcommerceSubOrder $sub): array
    {
        return app(EcommerceCancellationService::class)->quote($sub->fresh());
    }

    /** Wallet-paid, confirmed this long ago. */
    private function confirmed(int $ago = 0, string $method = 'wallet'): EcommerceSubOrder
    {
        $sub = $this->place($method, 2)->subOrders[0];
        $this->orders()->confirm($sub->id, $this->seller->id);
        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['confirmed_at' => now()->subSeconds($ago), 'created_at' => now()->subSeconds($ago)]);

        return $sub->fresh();
    }

    public function test_placed_and_just_confirmed_shares_are_free(): void
    {
        $sub = $this->place('wallet', 2)->subOrders[0];
        $q = $this->quote($sub);
        $this->assertTrue($q['can_cancel']);
        $this->assertSame('placed', $q['stage']);
        $this->assertEquals(0, $q['fee']);
        $this->assertEquals($sub->total, $q['refund_amount']);
        $this->assertNotNull($q['free_until']);

        $this->orders()->cancelByCustomer($sub->id, $this->user);
        $this->assertEquals(5000.0, $this->wallet());
        $this->assertEquals(0, $sub->fresh()->cancellation_fee);
        $this->assertEquals($sub->fresh()->total, $sub->fresh()->refunded_amount);
    }

    public function test_a_confirmed_share_is_free_inside_the_window_and_charged_after_it(): void
    {
        $sub = $this->confirmed(30);
        $this->assertEquals(0, $this->quote($sub)['fee'], 'inside the 2 minute window');

        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['confirmed_at' => now()->subSeconds(600)]);
        $q = $this->quote($sub);
        $this->assertEquals(round($sub->items_total * 0.08, 2), $q['fee']);
        $this->assertEquals(round($sub->total - $q['fee'], 2), $q['refund_amount'], 'delivery charge is refunded in full at this stage');
        $this->assertStringContainsString('fee applies', $q['warning_message']);
    }

    public function test_cancelling_after_the_window_keeps_the_fee_and_books_it_as_platform_revenue(): void
    {
        $sub = $this->confirmed(600);
        $before = $this->wallet();
        $q = $this->quote($sub);

        $cancelled = $this->orders()->cancelByCustomer($sub->id, $this->user, 'Changed my mind');

        $this->assertSame('cancelled', $cancelled->status->value);
        $this->assertEquals($q['fee'], $cancelled->cancellation_fee);
        $this->assertEquals($q['refund_amount'], $cancelled->refunded_amount);
        $this->assertEquals(round($before + $q['refund_amount'], 2), $this->wallet());
        $this->assertEquals($sub->total, round($q['refund_amount'] + $q['fee'], 2), 'every paisa is either refunded or the fee');
        $row = DB::table('ecommerce_sub_order_cancellations')->where('ecommerce_sub_order_id', $sub->id)->first();
        $this->assertEquals($q['fee'], $row->customer_fee);
        $this->assertEquals($q['fee'], $row->platform_amount);
        $this->assertSame('seller_confirmed', $row->stage);
        $this->assertSame(0, DB::table('ecommerce_seller_ledger')->count(), 'the seller earns nothing from a cancelled share');
    }

    public function test_a_packed_share_costs_more_gives_back_part_of_the_delivery_charge_and_restocks(): void
    {
        $stock = $this->stock('TEE%');
        $sub = $this->packed('wallet', 2);   // awaiting a courier
        $this->assertSame('awaiting_courier', $sub->fresh()->status->value);
        $q = $this->quote($sub);

        $this->assertSame('awaiting_courier', $q['stage']);
        $this->assertEquals(round($sub->items_total * 0.45, 2), $q['fee']);
        $this->assertEquals(round($sub->shipping_fee * 0.5, 2), $q['delivery_refund']);
        $this->assertEquals(round($sub->total - $q['fee'] - ($sub->shipping_fee - $q['delivery_refund']), 2), $q['refund_amount']);

        $cancelled = $this->orders()->cancelByCustomer($sub->id, $this->user);

        $this->assertEquals($q['refund_amount'], $cancelled->refunded_amount);
        $this->assertSame($stock, $this->stock('TEE%'), 'the packed goods are back on the shelf');
        $this->assertSame('cancelled', $this->courierJob($sub)->status);
    }

    public function test_cancelling_with_a_courier_on_the_way_pays_the_courier_out_of_the_fee(): void
    {
        $sub = $this->packed('wallet', 2);
        $driver = $this->makeDriver();
        app(CourierPoolService::class)->claim($driver, $this->courierJob($sub)->id);
        $this->assertSame('courier_assigned', $sub->fresh()->status->value);

        $q = $this->quote($sub);
        $this->assertSame('courier_assigned', $q['stage']);
        $this->assertEquals(round($sub->items_total * 0.55, 2), $q['fee']);
        $this->assertEquals(0, $q['delivery_refund'], 'the courier is already on the way');
        $this->assertEquals(20, $q['driver_compensation']);

        $this->orders()->cancelByCustomer($sub->id, $this->user);

        $this->assertEquals(20.0, (float) DB::table('driver_wallet')->where('user_id', $driver->id)->value('amount_balance'));
        $this->assertSame('ecommerce_cancel_driver_comp', DB::table('driver_wallet_history')->where('user_id', $driver->id)->value('remarks'));
        $row = DB::table('ecommerce_sub_order_cancellations')->where('ecommerce_sub_order_id', $sub->id)->first();
        $this->assertEquals(round($q['fee'] - 20, 2), $row->platform_amount);
        $this->assertEquals(round($sub->total - $q['fee'] - $sub->shipping_fee, 2), $sub->fresh()->refunded_amount);
    }

    public function test_the_courier_is_never_paid_more_than_the_fee(): void
    {
        DB::table('ecommerce_cancellation_fee_rules')->where('stage', 'courier_assigned')->update(['fee_type' => 'fixed', 'fee_value' => 5]);
        $sub = $this->packed('wallet', 2);
        $driver = $this->makeDriver();
        app(CourierPoolService::class)->claim($driver, $this->courierJob($sub)->id);

        $this->assertEquals(5, $this->quote($sub)['driver_compensation'], 'the policy says 20, the fee is 5');
        $this->orders()->cancelByCustomer($sub->id, $this->user);
        $this->assertEquals(5.0, (float) DB::table('driver_wallet')->where('user_id', $driver->id)->value('amount_balance'));
        $this->assertEquals(0.0, (float) DB::table('ecommerce_sub_order_cancellations')->where('ecommerce_sub_order_id', $sub->id)->value('platform_amount'));
    }

    public function test_once_the_courier_has_the_parcel_it_cannot_be_cancelled(): void
    {
        $sub = $this->packed('wallet', 2);
        $this->claimAndPickUp($sub, $this->makeDriver());
        $this->assertSame('out_for_delivery', $sub->fresh()->status->value);

        $q = $this->quote($sub);
        $this->assertFalse($q['can_cancel']);
        $this->assertStringContainsString('already has your parcel', $q['warning_message']);
        $this->assertSame('cannot_cancel', $this->refundCode(fn () => $this->orders()->cancelByCustomer($sub->id, $this->user)));
    }

    public function test_with_cash_nothing_is_charged_but_the_courier_is_still_paid_and_the_fee_is_only_shown(): void
    {
        $sub = $this->packed('cod', 2);
        $driver = $this->makeDriver();
        app(CourierPoolService::class)->claim($driver, $this->courierJob($sub)->id);
        $q = $this->quote($sub);

        $this->assertFalse($q['is_paid']);
        $this->assertGreaterThan(0, $q['fee']);
        $this->assertEquals(0, $q['refund_amount']);

        $cancelled = $this->orders()->cancelByCustomer($sub->id, $this->user);

        $this->assertEquals(0, $cancelled->cancellation_fee, 'no cash was collected, so no fee was');
        $this->assertEquals(0, $cancelled->refunded_amount);
        $this->assertEquals(0.0, $this->wallet());
        $this->assertEquals(20.0, (float) DB::table('driver_wallet')->where('user_id', $driver->id)->value('amount_balance'));
        $this->assertEquals(-20.0, (float) DB::table('ecommerce_sub_order_cancellations')->where('ecommerce_sub_order_id', $sub->id)->value('platform_amount'), 'the platform paid the courier and collected nothing');
    }

    public function test_no_courier_found_is_always_a_free_full_refund(): void
    {
        $sub = $this->packed('wallet', 2);
        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['status' => 'courier_unavailable']);
        $q = $this->quote($sub);

        $this->assertTrue($q['can_cancel']);
        $this->assertEquals(0, $q['fee']);
        $this->assertEquals($sub->total, $q['refund_amount']);
    }

    public function test_the_policy_can_close_cancelling_after_packing(): void
    {
        DB::table('ecommerce_cancellation_policies')->update(['allow_until_picked_up' => false]);
        $sub = $this->packed('wallet', 2);

        $this->assertFalse($this->quote($sub)['can_cancel']);
        $this->assertSame('cannot_cancel', $this->refundCode(fn () => $this->orders()->cancelByCustomer($sub->id, $this->user)));
        $this->assertTrue($this->quote($this->confirmed(600))['can_cancel'], 'earlier stages stay open');
    }

    public function test_a_fixed_fee_and_a_cap_and_the_fee_never_exceeds_what_is_left(): void
    {
        $sub = $this->confirmed(600);
        DB::table('ecommerce_cancellation_fee_rules')->where('stage', 'seller_confirmed')->update(['fee_type' => 'fixed', 'fee_value' => 30]);
        $this->assertEquals(30, $this->quote($sub)['fee']);

        DB::table('ecommerce_cancellation_fee_rules')->where('stage', 'seller_confirmed')->update(['fee_type' => 'percent', 'fee_value' => 50, 'fee_cap' => 25]);
        $this->assertEquals(25, $this->quote($sub)['fee'], 'capped');

        DB::table('ecommerce_cancellation_fee_rules')->where('stage', 'seller_confirmed')->update(['fee_type' => 'fixed', 'fee_value' => 99999, 'fee_cap' => null]);
        $q = $this->quote($sub);
        $this->assertEquals($sub->total, $q['fee'], 'cannot take more than the customer paid');
        $this->assertEquals(0, $q['refund_amount']);
        $before = $this->wallet();
        $this->orders()->cancelByCustomer($sub->id, $this->user);
        $this->assertEquals($before, $this->wallet(), 'nothing comes back, and nothing is overdrawn');
        $this->assertEquals($sub->total, $sub->fresh()->cancellation_fee);
    }

    public function test_a_rule_switched_off_means_free(): void
    {
        $sub = $this->confirmed(600);
        DB::table('ecommerce_cancellation_fee_rules')->where('stage', 'seller_confirmed')->update(['is_active' => false]);
        $this->assertEquals(0, $this->quote($sub)['fee']);
    }

    public function test_cancelling_twice_refunds_once(): void
    {
        $sub = $this->confirmed(600);
        $this->orders()->cancelByCustomer($sub->id, $this->user);
        $after = $this->wallet();

        $this->assertSame('cannot_cancel', $this->refundCode(fn () => $this->orders()->cancelByCustomer($sub->id, $this->user)));
        $this->assertEquals($after, $this->wallet());
        $this->assertSame(1, DB::table('ecommerce_sub_order_cancellations')->count());
    }

    public function test_the_convenience_fee_comes_back_with_the_refund_not_as_a_cancellation_fee(): void
    {
        \App\Models\Setting::query()->updateOrCreate(['name' => 'ecommerce_convenience_fee'], ['value' => '10']);
        \App\Models\Setting::clearSettingsCache();
        $sub = $this->confirmed(600);
        $this->assertEquals(10, $sub->platform_fee);

        $q = $this->quote($sub);
        $this->assertEquals(round($sub->total - $q['fee'], 2), $q['refund_amount'], 'refund = everything paid minus the cancellation fee');
    }

    public function test_the_books_show_the_fee_less_the_courier_and_the_refund_report_lists_it(): void
    {
        $confirmed = $this->confirmed(600);
        $this->orders()->cancelByCustomer($confirmed->id, $this->user);
        $feeA = $confirmed->fresh()->cancellation_fee;

        $packed = $this->packed('wallet', 2);
        app(CourierPoolService::class)->claim($this->makeDriver(), $this->courierJob($packed)->id);
        $this->orders()->cancelByCustomer($packed->id, $this->user);
        $feeB = $packed->fresh()->cancellation_fee;

        $reports = app(\Modules\Ecommerce\Services\EcommerceReportService::class);
        $f = $reports->build('finance', null, null);
        $row = $f['rows'][0];
        $this->assertEquals(round($feeA + $feeB, 2), $row['cancellation_fees']);
        $this->assertEquals(20, $row['courier_pay']);
        $this->assertEquals(round($feeA + $feeB - 20, 2), $row['platform_revenue'], 'no deliveries, so only the cancellation money');
        $this->assertEquals($row['platform_revenue'], $f['totals']['platform_revenue']);

        $refunds = collect($reports->build('refunds', null, null)['rows'])->firstWhere('kind', 'Cancelled by the customer');
        $this->assertSame(2, $refunds['count']);
        $this->assertEquals(round($feeA + $feeB, 2), $refunds['fees']);
        $this->assertEquals(round($confirmed->fresh()->refunded_amount + $packed->fresh()->refunded_amount, 2), $refunds['refunded']);
    }

    // ------------------------------------------------------------------ admin page

    public function test_only_finance_can_change_the_policy_and_a_view_only_admin_cannot(): void
    {
        $policy = DB::table('ecommerce_cancellation_policies')->first();
        $rule = DB::table('ecommerce_cancellation_fee_rules')->where('stage', 'packed')->first();
        $body = ['name' => 'Default', 'free_cancel_seconds' => 60, 'soft_after_confirm_seconds' => 30, 'allow_until_picked_up' => false, 'driver_comp_assigned' => 15, 'is_active' => true];
        $ruleBody = ['fee_type' => 'percent', 'fee_value' => 20, 'fee_cap' => 50, 'delivery_refund_pct' => 25, 'is_active' => true];

        $this->adminWith(['access-dashboard']);
        $this->post("/ecommerce/admin/cancellation-policies/{$policy->id}", $body)->assertForbidden();
        $this->postJson("/ecommerce/admin/cancellation-policies/fee-rules/{$rule->id}", $ruleBody)->assertForbidden();
        $this->assertEquals(120, DB::table('ecommerce_cancellation_policies')->value('free_cancel_seconds'));

        $this->adminWith(['access-dashboard', 'ecommerce-finance']);
        $this->postJson("/ecommerce/admin/cancellation-policies/{$policy->id}", $body)->assertStatus(201);
        $this->postJson("/ecommerce/admin/cancellation-policies/fee-rules/{$rule->id}", $ruleBody)->assertOk();

        $p = DB::table('ecommerce_cancellation_policies')->first();
        $this->assertEquals([60, 30, 0, 15.0], [$p->free_cancel_seconds, $p->soft_after_confirm_seconds, $p->allow_until_picked_up, (float) $p->driver_comp_assigned]);
        $r = DB::table('ecommerce_cancellation_fee_rules')->find($rule->id);
        $this->assertEquals([20.0, 50.0, 25.0], [(float) $r->fee_value, (float) $r->fee_cap, (float) $r->delivery_refund_pct]);
        $this->assertSame(2, DB::table('ecommerce_admin_actions')->whereIn('action', ['cancellation_policy_update', 'cancellation_fee_rule_update'])->count(), 'both changes are in the audit trail');
    }

    public function test_bad_values_are_refused(): void
    {
        $rule = DB::table('ecommerce_cancellation_fee_rules')->where('stage', 'packed')->first();
        $this->adminWith(['access-dashboard', 'ecommerce-finance']);
        $ok = ['fee_type' => 'percent', 'fee_value' => 10, 'fee_cap' => null, 'delivery_refund_pct' => 50, 'is_active' => true];

        $this->postJson("/ecommerce/admin/cancellation-policies/fee-rules/{$rule->id}", ['fee_value' => 150] + $ok)->assertStatus(422);
        $this->postJson("/ecommerce/admin/cancellation-policies/fee-rules/{$rule->id}", ['delivery_refund_pct' => 150] + $ok)->assertStatus(422);
        $this->postJson("/ecommerce/admin/cancellation-policies/fee-rules/{$rule->id}", ['fee_type' => 'multiplier'] + $ok)->assertStatus(422);
        $this->postJson("/ecommerce/admin/cancellation-policies/fee-rules/{$rule->id}", ['fee_value' => -1] + $ok)->assertStatus(422);
        $this->assertEquals(40.0, (float) DB::table('ecommerce_cancellation_fee_rules')->find($rule->id)->fee_value);
    }

    // ------------------------------------------------------------------ customer API

    public function test_the_customer_api_quotes_before_cancelling_and_cancels_with_the_fee(): void
    {
        $sub = $this->confirmed(600);
        $oid = $sub->ecommerce_order_id;
        Sanctum::actingAs($this->user);

        $q = $this->getJson("/api/v1/ecommerce/orders/{$oid}/sub-orders/{$sub->id}/cancel-quote")->assertOk()->json('data');
        $this->assertTrue($q['can_cancel']);
        $this->assertEquals(round($sub->items_total * 0.08, 2), $q['fee']);
        $this->assertNotEmpty($q['warning_message']);

        $res = $this->postJson("/api/v1/ecommerce/orders/{$oid}/sub-orders/{$sub->id}/cancel", ['reason' => 'Changed my mind'])->assertOk()->json('data.sub_orders.0');
        $this->assertSame('cancelled', $res['status']);
        $this->assertEquals($q['fee'], $res['cancellation_fee']);
        $this->assertEquals($q['refund_amount'], $res['refunded_amount']);

        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/ecommerce/orders/{$oid}/sub-orders/{$sub->id}/cancel-quote")->assertNotFound();
    }

    public function test_the_order_shows_cancel_as_possible_after_packing_only_when_the_policy_allows(): void
    {
        $sub = $this->packed('wallet', 2);
        Sanctum::actingAs($this->user);
        $oid = $sub->ecommerce_order_id;

        $this->assertTrue($this->getJson("/api/v1/ecommerce/orders/{$oid}")->json('data.sub_orders.0.can_cancel'));
        DB::table('ecommerce_cancellation_policies')->update(['allow_until_picked_up' => false]);
        $this->assertFalse($this->getJson("/api/v1/ecommerce/orders/{$oid}")->json('data.sub_orders.0.can_cancel'));
    }
}
