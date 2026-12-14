<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Services\EcommercePayoutService;
use Modules\Ecommerce\Services\EcommerceReportService;
use Modules\Ecommerce\Services\EcommerceStorePayoutMethodService;

/**
 * Reports: the numbers are the ones the shares, the ledger and the payouts hold, the range filters, and the CSV is safe
 * to open in a spreadsheet.
 */
class ReportsTest extends EcommerceReturnTestCase
{
    private function reports(): EcommerceReportService
    {
        return app(EcommerceReportService::class);
    }

    private function admin(array $permissions = ['access-dashboard']): void
    {
        $this->app->instance('access', new class($permissions)
        {
            public function __construct(private array $p)
            {
            }

            public function hasPermissions(array $permissions, $requireAll = false): bool
            {
                return array_intersect($permissions, $this->p) !== [];
            }

            public function __call($name, $arguments)
            {
                return false;
            }
        });
        Sanctum::actingAs(\App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Staff'])));
    }

    public function test_sales_by_day_adds_up_to_the_shares(): void
    {
        $a = $this->delivered();
        $b = $this->delivered();
        $c = $this->place('wallet', 1);   // placed, not delivered
        $cancelled = $this->place('wallet', 1);
        app(\Modules\Ecommerce\Services\EcommerceOrderService::class)->cancelByCustomer($cancelled->subOrders[0]->id, $this->user);
        $this->returns()->request($this->user, $a->id, $this->linesFor($a, 1), 'defective', null, ['p.jpg']);

        $r = $this->reports()->build('sales', null, null);
        $row = $r['rows'][0];

        $this->assertSame(now()->toDateString(), $row['day']);
        $this->assertSame(4, $row['orders']);
        $this->assertSame(1, $row['failed']);
        $this->assertSame(2, $row['delivered']);
        $this->assertEquals($a->total + $b->total + $c->subOrders[0]->total, $row['gmv'], 'the cancelled share is not GMV');
        $this->assertEquals($a->total + $b->total, $row['delivered_gmv']);
        $this->assertEquals($a->commission_amount + $b->commission_amount, $row['commission'], 'commission only counts on delivered shares');
        $this->assertEquals($cancelled->subOrders[0]->total, $row['refunded']);
        $this->assertSame(1, $row['returns']);
        $this->assertEquals($row['gmv'], $r['totals']['gmv']);
    }

    public function test_the_range_filters_by_the_day_the_order_was_placed(): void
    {
        $old = $this->delivered();
        DB::table('ecommerce_sub_orders')->where('id', $old->id)->update(['created_at' => now()->subDays(10)]);
        $this->delivered();

        $recent = $this->reports()->build('sales', now()->subDays(3)->toDateString(), now()->toDateString());
        $this->assertEquals(1, $recent['totals']['orders']);

        $all = $this->reports()->build('sales', now()->subDays(30)->toDateString(), now()->toDateString());
        $this->assertEquals(2, $all['totals']['orders']);
        $this->assertCount(2, $all['rows']);
        $this->assertSame(now()->subDays(10)->toDateString(), $all['rows'][0]['day'], 'oldest first');

        // Reversed dates are put right; an absurd range is capped at a year.
        $this->assertEquals(2, $this->reports()->build('sales', now()->toDateString(), now()->subDays(30)->toDateString())['totals']['orders']);
        [$s, $e] = $this->reports()->range('2000-01-01', now()->toDateString());
        $this->assertLessThanOrEqual(366, $s->diffInDays($e));
    }

    public function test_the_seller_report_ties_to_the_ledger_and_returns(): void
    {
        $a = $this->delivered();
        $r = $this->received($a, $this->linesFor($a, 1), 'defective');
        $this->returns()->sellerAccept($r->id, $this->seller->id, false);

        $row = $this->reports()->build('sellers', null, null)['rows'][0];
        $summary = app(\Modules\Ecommerce\Services\EcommerceSellerLedgerService::class)->summary($this->seller->id);

        $this->assertSame('One', $row['seller']);
        $this->assertEquals($a->seller_net, $row['seller_net']);
        $this->assertEquals($summary['balance'], $row['owed_now'], 'what the report says is owed is the ledger balance');
        $this->assertEquals(round($a->seller_net - $r->fresh()->seller_debit - $r->fresh()->seller_shipping_debit, 2), $row['owed_now']);
        $this->assertSame(1, $row['returns']);
        $this->assertEquals($a->fresh()->refunded_amount, $row['refunded']);
    }

    public function test_the_category_report_uses_delivered_item_revenue_and_commission(): void
    {
        $a = $this->delivered();   // 2 x Tee (100) and 3 x Odd (33.33), both 10%
        $r = $this->reports()->build('categories', null, null);

        $this->assertEquals(round(200 + 99.99, 2), $r['totals']['revenue']);
        $this->assertEquals(5, $r['totals']['units']);
        $this->assertEquals(round(20 + 9.999, 2), $r['totals']['commission'], 'commission per line, as the checkout rounds it');
        $this->assertNotNull($a);
    }

    public function test_the_payout_report_lists_batches_and_the_books_close(): void
    {
        \App\Models\Setting::query()->updateOrCreate(['name' => 'ecommerce_minimum_payout_amount'], ['value' => '1']);
        $this->app->bind(EcommerceStorePayoutMethodService::class, fn () => new class extends EcommerceStorePayoutMethodService {
            public function __construct()
            {
            }

            public function storeHasValidPayoutAccount(\Modules\Ecommerce\Models\EcommerceStore $store): bool
            {
                return true;
            }

            public function buildSnapshot(\Modules\Ecommerce\Models\EcommerceStore $store): ?array
            {
                return null;
            }
        });
        $this->delivered();
        DB::table('ecommerce_seller_ledger')->update(['available_at' => now()->subDay()]);
        $batch = app(EcommercePayoutService::class)->build($this->seller->id);
        $this->delivered();   // a second sale that is not batched yet

        $r = $this->reports()->build('payouts', null, null);
        $this->assertCount(1, $r['rows']);
        $this->assertSame($batch->payout_no, $r['rows'][0]['payout_no']);
        $l = $r['totals']['ledger'];
        $this->assertEquals($l['all_time_total'], round($l['paid'] + $l['in_pending_batches'] + $l['owed_not_yet_batched'], 2));
        $this->assertEquals($batch->amount, $l['in_pending_batches']);

        app(EcommercePayoutService::class)->markPaid($batch->id, 'UTR1', 9);
        $l = $this->reports()->build('payouts', null, null)['totals']['ledger'];
        $this->assertEquals($batch->amount, $l['paid']);
        $this->assertSame(0.0, $l['in_pending_batches']);
    }

    public function test_the_endpoints_serve_json_and_a_safe_csv_to_a_view_only_admin(): void
    {
        $sub = $this->delivered();
        DB::table('ecommerce_stores')->where('id', $this->seller->id)->update(['name' => '=HYPERLINK("http://evil","click")']);
        $this->admin();

        $json = $this->getJson('/ecommerce/admin/reports/data?report=sellers')->assertOk()->json();
        $this->assertSame(now()->toDateString(), $json['range']['to']);
        $this->assertSame('seller', $json['columns'][0]['key']);
        $this->getJson('/ecommerce/admin/reports/data?report=nonsense')->assertStatus(422);
        $this->getJson('/ecommerce/admin/reports/data?report=sales&from=notadate')->assertStatus(422);

        $csv = $this->get('/ecommerce/admin/reports/export?report=sellers');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=marketplace-sellers-', $csv->headers->get('Content-Disposition'));
        $body = $csv->streamedContent();
        $lines = array_map('str_getcsv', array_filter(explode("\n", $body)));
        $this->assertSame('Seller', $lines[0][0]);
        $this->assertStringStartsWith("'=HYPERLINK", $lines[1][0], 'a seller-chosen name cannot become a spreadsheet formula');
        $this->assertEquals($sub->seller_net, (float) $lines[1][5]);
    }

    public function test_someone_without_dashboard_access_gets_no_reports(): void
    {
        $this->delivered();
        $this->admin([]);
        $this->getJson('/ecommerce/admin/reports/data?report=sales')->assertForbidden();
        $this->get('/ecommerce/admin/reports/export?report=sales')->assertForbidden();
    }
}
