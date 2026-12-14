<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceSellerLedgerEntry;
use Modules\Ecommerce\Models\EcommerceSellerPayout;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommercePayoutService;
use Modules\Ecommerce\Services\EcommerceSellerLedgerService;
use Modules\Ecommerce\Services\EcommerceStorePayoutMethodService;

/**
 * Payout batches: what is swept, what is held back, how debits net against credits, and that nothing is paid twice.
 */
class SellerPayoutTest extends EcommerceReturnTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\Setting::query()->updateOrCreate(['name' => 'ecommerce_minimum_payout_amount'], ['value' => '100']);
        $this->hasAccount(true);
    }

    private function hasAccount(bool $has): void
    {
        $this->app->bind(EcommerceStorePayoutMethodService::class, fn () => new class($has) extends EcommerceStorePayoutMethodService {
            public function __construct(private bool $has)
            {
            }

            public function storeHasValidPayoutAccount(EcommerceStore $store): bool
            {
                return $this->has;
            }

            public function buildSnapshot(EcommerceStore $store): ?array
            {
                return ['method_name' => 'Bank', 'fields' => [['name' => 'account', 'value' => '123']]];
            }
        });
    }

    private function payouts(): EcommercePayoutService
    {
        return app(EcommercePayoutService::class);
    }

    private function payable(): void
    {
        DB::table('ecommerce_seller_ledger')->whereNull('payout_id')->update(['available_at' => now()->subDay()]);
    }

    public function test_a_batch_sweeps_the_due_credits_once(): void
    {
        $sub = $this->delivered();
        $this->assertNull($this->payouts()->build($this->seller->id), 'still inside the hold');

        $this->payable();
        $batch = $this->payouts()->build($this->seller->id);

        $this->assertNotNull($batch);
        $this->assertEquals($sub->seller_net, $batch->amount);
        $this->assertSame('pending', $batch->status);
        $this->assertSame(1, $batch->entry_count);
        $this->assertSame('Bank', $batch->payout_snapshot['method_name']);
        $this->assertSame($batch->id, EcommerceSellerLedgerEntry::query()->sole()->payout_id);
        $this->assertNull($this->payouts()->build($this->seller->id), 'the same money is never swept twice');
        $this->assertSame(1, EcommerceSellerPayout::query()->count());
    }

    public function test_nothing_is_built_without_a_payout_account_under_a_withhold_or_below_the_minimum(): void
    {
        $this->delivered();
        $this->payable();

        $this->hasAccount(false);
        $this->assertNull($this->payouts()->build($this->seller->id));
        $this->hasAccount(true);

        $this->payouts()->withhold($this->seller->id, null, 'Under investigation');
        $this->assertNull($this->payouts()->build($this->seller->id));
        $this->payouts()->resume($this->seller->id, null);

        \App\Models\Setting::query()->where('name', 'ecommerce_minimum_payout_amount')->update(['value' => '99999']);
        $this->assertNull($this->payouts()->build($this->seller->id));
        \App\Models\Setting::query()->where('name', 'ecommerce_minimum_payout_amount')->update(['value' => '100']);
        $this->assertNotNull($this->payouts()->build($this->seller->id));
    }

    public function test_a_share_with_an_open_return_or_a_withhold_is_left_out(): void
    {
        $open = $this->delivered();
        $held = $this->delivered();
        $fine = $this->delivered();
        $this->payable();
        $this->returns()->request($this->user, $open->id, $this->linesFor($open, 1), 'changed_mind', null, []);
        $this->payouts()->withhold($this->seller->id, $held->id, 'Check this one');

        $batch = $this->payouts()->build($this->seller->id);

        $this->assertEquals($fine->seller_net, $batch->amount);
        $this->assertSame(1, $batch->entry_count);
        $this->assertSame(2, EcommerceSellerLedgerEntry::query()->whereNull('payout_id')->count());

        $this->payouts()->resume($this->seller->id, $held->id);
        $this->assertEquals($held->seller_net, $this->payouts()->build($this->seller->id)->amount);
    }

    public function test_debits_net_against_credits_and_a_negative_balance_carries_over(): void
    {
        \App\Models\Setting::query()->where('name', 'ecommerce_minimum_payout_amount')->update(['value' => '1']);
        $a = $this->delivered();
        $b = $this->delivered();
        $this->payable();

        // A seller-fault return on share A is accepted: its debits come off whatever is paid next.
        $r = $this->received($a, $this->linesFor($a, 2, 3), 'defective');
        $this->returns()->sellerAccept($r->id, $this->seller->id, true);
        $debit = $r->fresh()->seller_debit + $r->fresh()->seller_shipping_debit;

        $batch = $this->payouts()->build($this->seller->id);
        $this->assertEquals(round($a->seller_net + $b->seller_net - $debit, 2), $batch->amount);
        $this->assertSame(0.0, app(EcommerceSellerLedgerService::class)->summary($this->seller->id)['balance']);

        // After a payout, a late return makes the balance negative; it waits for the next sale.
        $c = $this->delivered();
        $this->payouts()->markPaid($batch->id, 'UTR1', 9);
        $c2 = $this->received($c, $this->linesFor($c, 2, 3), 'defective');
        $this->returns()->sellerAccept($c2->id, $this->seller->id, true);
        DB::table('ecommerce_seller_ledger')->whereNull('payout_id')->update(['available_at' => now()->subDay()]);
        $summary = app(EcommerceSellerLedgerService::class)->summary($this->seller->id);
        $this->assertLessThan(0, $summary['available'], 'the seller owes the platform');
        $this->assertNull($this->payouts()->build($this->seller->id));

        $d = $this->delivered();
        $this->payable();
        $next = $this->payouts()->build($this->seller->id);
        $this->assertEquals(round($d->seller_net + $summary['available'], 2), $next->amount, 'the next sale pays the old debt first');
    }

    public function test_a_debit_comes_off_the_next_payout_even_while_its_share_has_another_return_open(): void
    {
        \App\Models\Setting::query()->where('name', 'ecommerce_minimum_payout_amount')->update(['value' => '1']);
        $a = $this->delivered();
        $first = $this->received($a, $this->linesFor($a, 1), 'defective');
        $this->returns()->sellerAccept($first->id, $this->seller->id, false);
        $this->returns()->request($this->user, $a->id, $this->linesFor($a, 0, 1), 'changed_mind', null, []);   // share A is frozen again
        $b = $this->delivered();
        $this->payable();

        $debit = $first->fresh()->seller_debit + $first->fresh()->seller_shipping_debit;
        $batch = $this->payouts()->build($this->seller->id);

        $this->assertEquals(round($b->seller_net - $debit, 2), $batch->amount, 'B pays out, A\'s credit stays held, but the money A\'s return cost is taken now');
        $this->assertSame(1, \Modules\Ecommerce\Models\EcommerceSellerLedgerEntry::query()->whereNull('payout_id')->count(), 'only A\'s frozen sale credit is left');
    }

    public function test_marking_paid_needs_a_reference_and_happens_once(): void
    {
        $this->delivered();
        $this->payable();
        $batch = $this->payouts()->build($this->seller->id);

        $this->assertSame('reference_required', $this->code(fn () => $this->payouts()->markPaid($batch->id, '  ', 9)));
        $paid = $this->payouts()->markPaid($batch->id, 'UTR-77', 9, 'Bank transfer');

        $this->assertSame('paid', $paid->status);
        $this->assertSame('UTR-77', $paid->reference_no);
        $this->assertNotNull($paid->paid_at);
        $this->assertSame('invalid_state', $this->code(fn () => $this->payouts()->markPaid($batch->id, 'UTR-78', 9)));
        $this->assertSame('invalid_state', $this->code(fn () => $this->payouts()->cancel($batch->id, 9)));
        $this->assertEquals($batch->amount, app(EcommerceSellerLedgerService::class)->summary($this->seller->id)['paid_out']);
    }

    public function test_cancelling_a_batch_releases_its_entries(): void
    {
        $sub = $this->delivered();
        $this->payable();
        $batch = $this->payouts()->build($this->seller->id);

        $cancelled = $this->payouts()->cancel($batch->id, 9, 'Wrong account');

        $this->assertSame('cancelled', $cancelled->status);
        $this->assertNull(EcommerceSellerLedgerEntry::query()->sole()->payout_id);
        $this->assertEquals($sub->seller_net, $this->payouts()->build($this->seller->id)->amount, 'payable again');
    }

    public function test_a_missed_sale_credit_is_posted_before_the_batches_are_built(): void
    {
        $sub = $this->delivered();
        DB::table('ecommerce_seller_ledger')->delete();
        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['delivered_at' => now()->subDays(5)]);

        $this->assertSame(1, $this->payouts()->buildAll(), 'the ledger was empty, yet the sweep finds the delivered share and pays it');
        $this->assertEquals($sub->seller_net, EcommerceSellerPayout::query()->sole()->amount);
    }

    public function test_the_ledger_balance_always_equals_credits_minus_debits(): void
    {
        $a = $this->delivered();
        $r = $this->received($a, $this->lines(1), 'defective');
        $this->returns()->sellerAccept($r->id, $this->seller->id, false);
        app(EcommerceSellerLedgerService::class)->adjust($this->seller->id, -25.5, 'Packaging fee', 9, 'k1');
        app(EcommerceSellerLedgerService::class)->adjust($this->seller->id, -25.5, 'Packaging fee', 9, 'k1');   // double click

        $sum = round((float) EcommerceSellerLedgerEntry::query()->sum('amount'), 2);
        $this->assertEquals($sum, app(EcommerceSellerLedgerService::class)->summary($this->seller->id)['balance']);
        $this->assertEquals(round($a->seller_net - $r->fresh()->seller_debit - $r->fresh()->seller_shipping_debit - 25.5, 2), $sum);
    }

    private function code(callable $fn): ?string
    {
        try {
            $fn();
        } catch (EcommerceOrderException $e) {
            return $e->errorCode;
        }

        return null;
    }
}
