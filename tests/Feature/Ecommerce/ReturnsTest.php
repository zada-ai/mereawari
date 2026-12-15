<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Models\EcommerceSellerLedgerEntry;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceOrderService;
use Modules\Ecommerce\Services\EcommerceReturnService;
use Modules\Ecommerce\Services\EcommerceSellerLedgerService;
use Tests\Feature\Ecommerce\Concerns\RecordsFirebase;

/**
 * Returns after delivery and the money rules: refund breakdown by fault, cumulative partial returns, who is debited,
 * one refund per return however it is triggered, and the seller ledger / payout freeze that follows.
 */
class ReturnsTest extends EcommerceReturnTestCase
{

    // ------------------------------------------------------------------ delivery side

    public function test_delivery_opens_the_return_window_and_credits_the_seller_after_the_hold(): void
    {
        $sub = $this->delivered();
        $sale = EcommerceSellerLedgerEntry::query()->where('type', 'sale')->sole();

        $this->assertEquals($sub->seller_net, $sale->amount);
        $this->assertSame($sub->id, $sale->ecommerce_sub_order_id);
        $this->assertEqualsWithDelta(now()->addDays(3)->timestamp, $sale->available_at->timestamp, 5);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $sub->return_deadline_at->timestamp, 5);

        // The credit is not payable until the hold ends, and only once however often it is posted.
        $this->assertSame(0.0, app(EcommerceSellerLedgerService::class)->summary($this->seller->id)['available']);
        $this->assertEquals($sub->seller_net, app(EcommerceSellerLedgerService::class)->summary($this->seller->id)['pending']);
        app(EcommerceSellerLedgerService::class)->recordSale($sub);
        $this->assertSame(1, EcommerceSellerLedgerEntry::query()->where('type', 'sale')->count());
    }

    // ------------------------------------------------------------------ the numbers

    public function test_a_whole_share_return_for_a_seller_fault_refunds_everything_and_charges_the_seller_the_shipping(): void
    {
        $sub = $this->delivered();
        $plan = $this->returns()->quote($sub, $this->lines(2, 3), 'defective');

        $items = round(200 + 99.99, 2);                // 299.99
        $tax = round(20 + 9.999, 2);                   // line taxes: 10% of 200 and of 99.99 -> 20.00 + 10.00
        $this->assertSame('seller', $plan['fault']);
        $this->assertEquals($items, $plan['items_refund']);
        $this->assertEquals($sub->tax_total, $plan['tax_refund'], 'every unit of tax comes back, to the cent');
        $this->assertEquals(5.0, $plan['handling_refund']);
        $this->assertEquals($sub->shipping_fee, $plan['shipping_refund']);
        $this->assertEquals(0.0, $plan['return_shipping_charge']);
        $this->assertEquals(round($items + $sub->tax_total + 5 + $sub->shipping_fee, 2), $plan['refund_amount']);
        $this->assertEquals((float) $sub->total, $plan['refund_amount'], 'a full return gives back exactly what was paid');

        $commission = round(200 * 0.10, 2) + round(99.99 * 0.10, 2);
        $this->assertEquals(round($commission, 2), $plan['commission_reversed']);
        $this->assertEquals(round($items + 5 - $commission, 2), $plan['seller_debit']);
        $this->assertEquals(round($sub->courier_total_price + $sub->shipping_fee, 2), $plan['seller_shipping_debit']);
    }

    public function test_a_change_of_mind_partial_return_keeps_shipping_and_the_customer_pays_the_return_courier(): void
    {
        $sub = $this->delivered();
        $plan = $this->returns()->quote($sub, $this->lines(1), 'changed_mind');   // one Tee

        $this->assertSame('customer', $plan['fault']);
        $this->assertEquals(100.0, $plan['items_refund']);
        $this->assertEquals(10.0, $plan['tax_refund']);
        $this->assertEquals(0.0, $plan['handling_refund']);
        $this->assertEquals(0.0, $plan['shipping_refund']);
        $this->assertEquals(round(min($sub->courier_total_price, 110), 2), $plan['return_shipping_charge']);
        $this->assertEquals(round(110 - $plan['return_shipping_charge'], 2), $plan['refund_amount']);
        $this->assertEquals(90.0, $plan['seller_debit'], 'items net of the 10% commission');
        $this->assertEquals(0.0, $plan['seller_shipping_debit'], 'the customer pays, not the seller');
    }

    public function test_a_whole_share_change_of_mind_gets_handling_back_but_not_the_delivery_charge(): void
    {
        $sub = $this->delivered();
        $plan = $this->returns()->quote($sub, $this->lines(2, 3), 'changed_mind');

        $this->assertEquals(5.0, $plan['handling_refund']);
        $this->assertEquals(0.0, $plan['shipping_refund'], 'the customer chose to send it back: the forward delivery stays paid');
        $this->assertEquals($sub->total - $sub->shipping_fee - $plan['return_shipping_charge'], $plan['refund_amount']);
    }

    public function test_partial_returns_add_up_to_the_whole_with_no_rounding_drift(): void
    {
        // Three single-unit returns of the odd-priced line, one after another.
        $sub = $this->delivered();
        $totals = ['items' => 0.0, 'tax' => 0.0, 'commission' => 0.0];
        for ($n = 1; $n <= 3; $n++) {
            $r = $this->returns()->request($this->user, $sub->id, $this->lines(0, 1), 'changed_mind', null, [])['return'];
            $this->returns()->sellerApprove($r->id, $this->seller->id);
            $this->returns()->markPickedUp($r->id);
            $this->returns()->markReceived($r->id);
            $this->returns()->sellerAccept($r->id, $this->seller->id, false);
            $r->refresh();
            $totals['items'] += $r->items_refund;
            $totals['tax'] += $r->tax_refund;
            $totals['commission'] += $r->commission_reversed;
        }

        $odd = $sub->items->firstWhere('id', $this->oddItem);
        $this->assertEquals(round($odd->unit_price * 3, 2), round($totals['items'], 2));
        $this->assertEquals($odd->tax_amount, round($totals['tax'], 2), 'the three parts of the tax equal the line tax');
        $this->assertEquals(round($odd->line_total * 0.10, 2), round($totals['commission'], 2));
        $this->assertSame('too_many', $this->refundCode(fn () => $this->returns()->quote($sub->fresh(), $this->lines(0, 1), 'defective')), 'nothing of that line is left to return');
    }

    // ------------------------------------------------------------------ rules at request time

    public function test_the_rules_around_requesting(): void
    {
        $sub = $this->delivered();
        $stranger = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve', 'mobile' => '1']));

        $this->assertSame('not_found', $this->refundCode(fn () => $this->returns()->request($stranger, $sub->id, $this->lines(1), 'defective', null, ['p'])));
        $this->assertSame('photos_required', $this->refundCode(fn () => $this->returns()->request($this->user, $sub->id, $this->lines(1), 'defective', null, [])));
        $this->assertSame('invalid_reason', $this->refundCode(fn () => $this->returns()->request($this->user, $sub->id, $this->lines(1), 'bored', null, [])));
        $this->assertSame('no_items', $this->refundCode(fn () => $this->returns()->request($this->user, $sub->id, [], 'changed_mind', null, [])));
        $this->assertSame('too_many', $this->refundCode(fn () => $this->returns()->request($this->user, $sub->id, $this->lines(3), 'changed_mind', null, [])));
        $this->assertSame('invalid_item', $this->refundCode(fn () => $this->returns()->request($this->user, $sub->id, [['item_id' => 99999, 'quantity' => 1]], 'changed_mind', null, [])));

        $first = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        $this->assertSame('return_open', $this->refundCode(fn () => $this->returns()->request($this->user, $sub->id, $this->lines(0, 1), 'changed_mind', null, [])));
        $this->assertSame('requested', $first->status->value);
    }

    public function test_the_window_not_delivered_and_not_returnable(): void
    {
        $sub = $this->delivered();
        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['delivered_at' => now()->subDays(8)]);
        $this->assertSame('window_closed', $this->refundCode(fn () => $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])));
        $this->assertSame(['window_closed', 'window_closed'], array_column($this->returns()->eligibility($sub->fresh()), 'reason'));

        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['delivered_at' => now()]);
        DB::table('ecommerce_sub_order_items')->where('id', $this->teeItem)->update(['is_returnable' => false]);
        $this->assertSame('not_returnable', $this->refundCode(fn () => $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])));

        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['status' => 'packed']);
        $this->assertSame('not_delivered', $this->refundCode(fn () => $this->returns()->request($this->user, $sub->id, $this->lines(0, 1), 'changed_mind', null, [])));
    }

    public function test_a_replayed_request_returns_the_same_return(): void
    {
        $sub = $this->delivered();
        $a = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [], 'tok-1');
        $b = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [], 'tok-1');

        $this->assertFalse($a['replayed']);
        $this->assertTrue($b['replayed']);
        $this->assertSame($a['return']->id, $b['return']->id);
        $this->assertSame(1, EcommerceReturnRequest::query()->count());
    }

    // ------------------------------------------------------------------ approval

    public function test_seller_fault_returns_are_approved_at_once_and_change_of_mind_waits_for_the_seller(): void
    {
        $sub = $this->delivered();
        $fault = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'damaged', 'cracked', ['p.jpg'])['return'];
        $this->assertSame('approved', $fault->status->value);
        $this->assertSame('auto', $fault->approved_by);
        $this->returns()->cancel($this->user, $fault->id);

        $mind = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        $this->assertSame('requested', $mind->status->value);
        $this->assertEqualsWithDelta(now()->addHours(48)->timestamp, $mind->decide_by->timestamp, 5);
        $this->assertSame('not_found', $this->refundCode(fn () => $this->returns()->sellerApprove($mind->id, 999)), 'another seller cannot answer it');
    }

    public function test_the_seller_can_approve_or_reject_a_change_of_mind_but_not_refuse_a_defect(): void
    {
        $sub = $this->delivered();
        $mind = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        $this->assertSame('not_found', $this->refundCode(fn () => $this->returns()->sellerReject($mind->id, 999, 'no')));

        $this->returns()->sellerReject($mind->id, $this->seller->id, 'Worn');
        $this->assertSame('rejected', $mind->fresh()->status->value);
        $this->assertSame('invalid_state', $this->refundCode(fn () => $this->returns()->sellerApprove($mind->id, $this->seller->id)));

        $defect = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'defective', null, ['p.jpg'])['return'];
        $this->assertSame('invalid_state', $this->refundCode(fn () => $this->returns()->sellerReject($defect->id, $this->seller->id, 'no')), 'already approved: the seller inspects on arrival instead');
    }

    public function test_the_sellers_silence_approves_a_change_of_mind(): void
    {
        $sub = $this->delivered();
        $mind = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];

        $this->assertSame(0, $this->returns()->processDue());
        DB::table('ecommerce_return_requests')->where('id', $mind->id)->update(['decide_by' => now()->subMinute()]);
        $this->assertSame(1, $this->returns()->processDue());
        $this->assertSame('approved', $mind->fresh()->status->value);
        $this->assertSame('auto', $mind->fresh()->approved_by);
        $this->assertSame(0, $this->returns()->processDue());
    }

    // ------------------------------------------------------------------ refunds

    public function test_accepting_the_parcel_refunds_once_debits_the_seller_and_restocks_resellable_goods(): void
    {
        $sub = $this->delivered();
        $wallet = $this->wallet();
        $stock = $this->stock('TEE%');
        $r = $this->received($sub, $this->lines(1), 'defective');   // one Tee, seller fault

        $this->returns()->sellerAccept($r->id, $this->seller->id, true);

        $r->refresh();
        $this->assertSame('refunded', $r->status->value);
        $this->assertEquals(round($wallet + $r->refund_amount, 2), $this->wallet());
        $this->assertEquals($r->refund_amount, EcommerceSubOrder::query()->find($sub->id)->refunded_amount);
        $this->assertSame($stock + 1, $this->stock('TEE%'), 'resellable goods go back on the shelf');
        $debits = EcommerceSellerLedgerEntry::query()->where('ecommerce_return_request_id', $r->id)->orderBy('type')->get();
        $this->assertEquals(-$r->seller_debit, $debits->firstWhere('type', 'return_refund')->amount);
        $this->assertEquals(-$r->seller_shipping_debit, $debits->firstWhere('type', 'return_shipping')->amount);

        // A second tap, the sweep or an admin cannot pay again.
        $this->assertSame('invalid_state', $this->refundCode(fn () => $this->returns()->sellerAccept($r->id, $this->seller->id, true)));
        $this->assertSame(0, $this->returns()->processDue());
        $this->assertEquals(round($wallet + $r->refund_amount, 2), $this->wallet());
        $this->assertSame(2, EcommerceSellerLedgerEntry::query()->where('ecommerce_return_request_id', $r->id)->count());
    }

    public function test_goods_that_are_not_resellable_stay_off_the_shelf(): void
    {
        $sub = $this->delivered();
        $stock = $this->stock('TEE%');
        $r = $this->received($sub, $this->lines(1), 'damaged');
        $this->returns()->sellerAccept($r->id, $this->seller->id, false);

        $this->assertSame($stock, $this->stock('TEE%'));
        $this->assertFalse($r->fresh()->resellable);
    }

    public function test_a_parcel_nobody_inspects_is_paid_after_the_release_days_without_restocking(): void
    {
        $sub = $this->delivered();
        $stock = $this->stock('TEE%');
        $wallet = $this->wallet();
        $r = $this->received($sub, $this->lines(1), 'defective');

        $this->assertEqualsWithDelta(now()->addDays(3)->timestamp, $r->auto_release_at->timestamp, 5);
        $this->assertSame(0, $this->returns()->processDue());
        DB::table('ecommerce_return_requests')->where('id', $r->id)->update(['auto_release_at' => now()->subMinute()]);
        $this->assertSame(1, $this->returns()->processDue());

        $this->assertSame('refunded', $r->fresh()->status->value);
        $this->assertEquals(round($wallet + $r->refund_amount, 2), $this->wallet());
        $this->assertSame($stock, $this->stock('TEE%'));
        $this->assertSame(0, $this->returns()->processDue());
    }

    public function test_cash_on_delivery_orders_are_refunded_to_the_wallet_too(): void
    {
        $sub = $this->delivered('cod');
        $this->assertSame(0.0, $this->wallet());
        $r = $this->received($sub, $this->lines(2, 3), 'wrong_item');
        $this->returns()->sellerAccept($r->id, $this->seller->id, true);

        $this->assertEquals((float) $sub->total, $this->wallet(), 'the platform holds the cash, so it pays the credit');
    }

    // ------------------------------------------------------------------ disputes

    public function test_a_seller_problem_report_goes_to_an_admin_who_can_refund_or_reject(): void
    {
        $sub = $this->delivered();
        $r = $this->received($sub, $this->lines(1), 'defective');
        $this->returns()->sellerReportProblem($r->id, $this->seller->id, 'Empty box');
        $this->assertSame('disputed', $r->fresh()->status->value);
        $this->assertNull($r->fresh()->auto_release_at, 'a dispute stops the automatic release');
        $this->assertSame(0, $this->returns()->processDue());

        $this->returns()->adminDecide($r->id, 7, 'reject', null, 'Photos show an empty box');
        $this->assertSame('admin_rejected', $r->fresh()->status->value);
        $this->assertSame(0, EcommerceSellerLedgerEntry::query()->where('ecommerce_return_request_id', $r->id)->count());

        $sub2 = $this->delivered();
        $r2 = $this->received($sub2, $this->lines(1), 'defective');
        $wallet = $this->wallet();
        $this->returns()->sellerReportProblem($r2->id, $this->seller->id, 'Used');
        $this->returns()->adminDecide($r2->id, 7, 'approve', 'platform', 'Courier damaged it', false);

        $r2->refresh();
        $this->assertSame('refunded', $r2->status->value);
        $this->assertSame('platform', $r2->fault);
        $this->assertEquals(0.0, $r2->seller_shipping_debit, 'platform fault: the seller does not pay the shipping');
        $this->assertEquals(round($wallet + $r2->refund_amount, 2), $this->wallet());
    }

    public function test_a_rejected_change_of_mind_can_be_appealed_in_time_and_an_admin_can_overrule(): void
    {
        $sub = $this->delivered();
        $r = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        $this->returns()->sellerReject($r->id, $this->seller->id, 'Worn');

        $this->returns()->appeal($this->user, $r->id, 'It was never worn');
        $this->assertSame('disputed', $r->fresh()->status->value);
        $this->assertSame('customer', $r->fresh()->dispute_by);

        $this->returns()->adminDecide($r->id, 7, 'approve', null, 'Customer is right');
        $this->assertSame('approved', $r->fresh()->status->value, 'no parcel yet: it goes on to pickup');
        $this->assertSame('admin', $r->fresh()->approved_by);
    }

    public function test_an_appeal_after_the_window_or_for_the_wrong_customer_is_refused(): void
    {
        $sub = $this->delivered();
        $r = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        $this->returns()->sellerReject($r->id, $this->seller->id, 'Worn');
        $stranger = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve', 'mobile' => '2']));
        $this->assertSame('not_found', $this->refundCode(fn () => $this->returns()->appeal($stranger, $r->id, null)));

        DB::table('ecommerce_return_requests')->where('id', $r->id)->update(['rejected_at' => now()->subDays(4)]);
        $this->assertSame('appeal_closed', $this->refundCode(fn () => $this->returns()->appeal($this->user, $r->id, null)));
    }

    public function test_an_admin_can_refund_without_a_return_and_re_price_by_fault(): void
    {
        $sub = $this->delivered();
        $r = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        $this->assertGreaterThan(0, $r->return_shipping_charge);

        $wallet = $this->wallet();
        $this->returns()->adminDecide($r->id, 7, 'refund_without_return', 'seller', 'Keep it, sorry');

        $r->refresh();
        $this->assertSame('refunded', $r->status->value);
        $this->assertEquals(0.0, $r->return_shipping_charge, 're-priced as the seller\'s fault: no courier charge');
        $this->assertEquals(110.0, $r->refund_amount);
        $this->assertEquals(round($wallet + 110, 2), $this->wallet());
        $this->assertSame($this->stock('TEE%'), 18, 'nothing came back, nothing is restocked');
    }

    public function test_the_customer_can_withdraw_before_pickup_but_not_after(): void
    {
        $sub = $this->delivered();
        $r = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'defective', null, ['p.jpg'])['return'];
        $this->returns()->cancel($this->user, $r->id);
        $this->assertSame('cancelled', $r->fresh()->status->value);

        // The units are free again.
        $r2 = $this->returns()->request($this->user, $sub->id, $this->lines(2), 'defective', null, ['p.jpg'])['return'];
        $this->returns()->markPickedUp($r2->id);
        $this->assertSame('invalid_state', $this->refundCode(fn () => $this->returns()->cancel($this->user, $r2->id)));
    }

    // ------------------------------------------------------------------ the payout side

    public function test_an_open_return_freezes_the_shares_credit_and_a_refund_nets_against_it(): void
    {
        $sub = $this->delivered();
        DB::table('ecommerce_seller_ledger')->update(['available_at' => now()->subDay()]);
        $ledger = app(EcommerceSellerLedgerService::class);
        $this->assertEquals($sub->seller_net, $ledger->summary($this->seller->id)['available']);

        $r = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        $frozen = $ledger->summary($this->seller->id);
        $this->assertSame(0.0, $frozen['available']);
        $this->assertEquals($sub->seller_net, $frozen['held']);

        $this->returns()->sellerApprove($r->id, $this->seller->id);
        $this->returns()->markPickedUp($r->id);
        $this->returns()->markReceived($r->id);
        $this->returns()->sellerAccept($r->id, $this->seller->id, true);

        $after = $ledger->summary($this->seller->id);
        $r->refresh();
        $this->assertEquals(round($sub->seller_net - $r->seller_debit - $r->seller_shipping_debit, 2), $after['balance']);
        $this->assertEquals($after['balance'], $after['available'], 'the return is closed, so the rest is payable');
    }

    public function test_an_admin_withhold_holds_back_a_share_or_a_whole_seller(): void
    {
        $sub = $this->delivered();
        DB::table('ecommerce_seller_ledger')->update(['available_at' => now()->subDay()]);
        $ledger = app(EcommerceSellerLedgerService::class);

        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['payout_withheld_at' => now()]);
        $this->assertSame(0.0, $ledger->summary($this->seller->id)['available']);
        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['payout_withheld_at' => null]);
        $this->assertGreaterThan(0, $ledger->summary($this->seller->id)['available']);

        DB::table('ecommerce_stores')->where('id', $this->seller->id)->update(['payout_withheld_at' => now()]);
        $this->assertSame(0.0, $ledger->summary($this->seller->id)['available']);
    }

    public function test_a_missed_delivery_callback_is_backfilled(): void
    {
        $sub = $this->delivered();
        DB::table('ecommerce_seller_ledger')->delete();

        $this->assertSame(1, app(EcommerceSellerLedgerService::class)->backfillSales());
        $this->assertSame(0, app(EcommerceSellerLedgerService::class)->backfillSales());
        $this->assertEquals($sub->seller_net, EcommerceSellerLedgerEntry::query()->where('type', 'sale')->sole()->amount);
    }

    public function test_a_cash_order_is_marked_paid_when_its_goods_are_delivered_and_a_wallet_order_already_was(): void
    {
        $cash = $this->delivered('cod');
        $this->assertTrue((bool) \Modules\Ecommerce\Models\EcommerceOrder::query()->find($cash->ecommerce_order_id)->is_paid);
        $this->assertNotNull(\Modules\Ecommerce\Models\EcommerceOrder::query()->find($cash->ecommerce_order_id)->paid_at);

        $placed = $this->place('cod', 1);
        $this->assertFalse((bool) $placed->fresh()->is_paid, 'not paid while undelivered');
    }
}
