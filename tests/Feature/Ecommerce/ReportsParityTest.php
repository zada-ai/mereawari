<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Exports\ReportExport;
use Modules\Ecommerce\Services\EcommerceOrderService;
use Modules\Ecommerce\Services\EcommerceReportService;

/**
 * The orders, finance and refunds reports, the quick date choices, the filters and the Excel export: the numbers
 * tie to the shares, the returns and the ledger, and nothing a seller typed can run as a spreadsheet formula.
 */
class ReportsParityTest extends EcommerceReturnTestCase
{
    private function reports(): EcommerceReportService
    {
        return app(EcommerceReportService::class);
    }

    private function admin(): void
    {
        $this->app->instance('access', new class
        {
            public function hasPermissions(array $permissions, $requireAll = false): bool
            {
                return true;
            }

            public function __call($name, $arguments)
            {
                return false;
            }
        });
        Sanctum::actingAs(\App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Staff'])));
    }

    // ------------------------------------------------------------------ orders

    public function test_the_orders_report_has_one_line_per_share_with_its_money_and_filters(): void
    {
        $a = $this->delivered('wallet');
        $b = $this->delivered('cod');
        $placed = $this->place('wallet', 1);

        $all = $this->reports()->build('orders', null, null);
        $this->assertCount(3, $all['rows']);
        $line = collect($all['rows'])->firstWhere('share_no', $a->sub_order_no);
        $this->assertSame('One', $line['seller']);
        $this->assertSame('delivered', $line['status']);
        $this->assertSame('wallet', $line['payment']);
        $this->assertEquals($a->total, $line['total']);
        $this->assertEquals($a->commission_amount, $line['commission']);
        $this->assertEquals($a->seller_net, $line['seller_net']);
        $this->assertEquals($a->total + $b->total + $placed->subOrders[0]->total, $all['totals']['total']);

        $cod = $this->reports()->build('orders', null, null, ['payment' => 'cod']);
        $this->assertSame([$b->sub_order_no], array_column($cod['rows'], 'share_no'));

        $delivered = $this->reports()->build('orders', null, null, ['status' => 'delivered']);
        $this->assertCount(2, $delivered['rows']);

        $none = $this->reports()->build('orders', null, null, ['seller_id' => 9999]);
        $this->assertSame([], $none['rows']);
        $this->assertSame(0.0, $none['totals']['total']);

        // an unknown payment or status is ignored, not trusted
        $this->assertCount(3, $this->reports()->build('orders', null, null, ['payment' => "x' or '1'='1"])['rows']);
    }

    public function test_a_screen_preview_is_limited_but_an_export_gets_everything(): void
    {
        $this->delivered();
        $this->delivered();
        $this->delivered();

        $this->assertCount(2, $this->reports()->build('orders', null, null, [], 2)['rows']);
        $this->assertCount(3, $this->reports()->build('orders', null, null, [], EcommerceReportService::EXPORT_LIMIT)['rows']);
    }

    public function test_the_orders_report_never_lists_unpaid_shares(): void
    {
        $this->delivered();
        $this->place('online', 1);   // waiting for the gateway

        $this->assertCount(1, $this->reports()->build('orders', null, null)['rows']);
    }

    // ------------------------------------------------------------------ finance

    public function test_finance_adds_up_and_commission_comes_back_when_a_return_is_refunded(): void
    {
        $a = $this->delivered();
        $b = $this->delivered();
        $r = $this->received($a, $this->linesFor($a, 1), 'defective');
        $this->returns()->sellerAccept($r->id, $this->seller->id, false);
        $r = $r->fresh();
        $this->assertSame('refunded', $r->status->value);
        $this->assertGreaterThan(0, (float) $r->commission_reversed);

        // a return that is only ASKED for has its commission figure worked out, but nothing is given back yet
        $open = $this->returns()->request($this->user, $b->id, $this->linesFor($b, 1), 'defective', null, ['p.jpg'])['return'];
        $this->assertGreaterThan(0, (float) $open->commission_reversed);

        $f = $this->reports()->build('finance', null, null);
        $row = $f['rows'][0];

        $this->assertSame(2, $row['shares']);
        $this->assertEquals($a->total + $b->total, $row['collected']);
        $this->assertEquals(round($a->items_total + $b->items_total, 2), $row['items']);
        $this->assertEquals($a->commission_amount + $b->commission_amount, $row['commission']);
        $this->assertEquals((float) $r->commission_reversed, $row['commission_reversed']);
        $this->assertEquals(round($row['commission'] - $row['commission_reversed'], 2), $row['net_commission']);
        $this->assertEquals($a->seller_net + $b->seller_net, $row['seller_net']);
        $this->assertEquals($a->fresh()->refunded_amount, $row['refunded']);
        $this->assertEquals($row['net_commission'], $f['totals']['net_commission']);

        // platform revenue + what sellers earn (net of returns) + tax and delivery collected = what was collected, less refunds
        $ledger = app(\Modules\Ecommerce\Services\EcommerceSellerLedgerService::class)->summary($this->seller->id);
        $this->assertEquals(round($f['totals']['seller_net'] - (float) $r->seller_debit - (float) $r->seller_shipping_debit, 2), $ledger['balance'], 'seller side ties to the ledger');
    }

    public function test_finance_can_be_narrowed_to_one_seller(): void
    {
        $this->delivered();

        $this->assertEquals(1, $this->reports()->build('finance', null, null, ['seller_id' => $this->seller->id])['totals']['shares']);
        $this->assertEquals(0, $this->reports()->build('finance', null, null, ['seller_id' => 9999])['totals']['shares']);
    }

    // ------------------------------------------------------------------ refunds

    public function test_refunds_are_listed_by_why_and_add_up_to_what_the_shares_refunded(): void
    {
        $cancelled = $this->place('wallet', 1);
        app(EcommerceOrderService::class)->cancelByCustomer($cancelled->subOrders[0]->id, $this->user);
        $rejected = $this->place('wallet', 1);
        app(EcommerceOrderService::class)->reject($rejected->subOrders[0]->id, $this->seller->id, 'Out of stock');
        $delivered = $this->delivered();
        $r = $this->received($delivered, $this->linesFor($delivered, 1), 'defective');
        $this->returns()->sellerAccept($r->id, $this->seller->id, false);
        $this->returns()->request($this->user, $this->delivered()->id, $this->lines(1), 'defective', null, ['p.jpg']);   // asked, not refunded

        $report = $this->reports()->build('refunds', null, null);
        $by = array_column($report['rows'], null, 'kind');

        $this->assertSame(1, $by['Cancelled by the customer']['count']);
        $this->assertEquals($cancelled->subOrders[0]->total, $by['Cancelled by the customer']['refunded']);
        $this->assertSame(1, $by['Rejected by the seller']['count']);
        $this->assertEquals($rejected->subOrders[0]->total, $by['Rejected by the seller']['refunded']);
        $this->assertSame(1, $by['Returns refunded']['count']);
        $this->assertEquals((float) $r->fresh()->refund_amount, $by['Returns refunded']['refunded']);
        $this->assertSame(1, $report['totals']['returns_not_refunded']);

        // every kind together is what the shares say they refunded
        $this->assertEqualsWithDelta((float) DB::table('ecommerce_sub_orders')->sum('refunded_amount'), $report['totals']['refunded'], 0.005);
    }

    // ------------------------------------------------------------------ dates, filters, exports

    public function test_the_quick_date_choices(): void
    {
        $today = now()->toDateString();

        $this->assertSame([$today, $today], $this->reports()->resolvePreset('today', null, null));
        $this->assertSame([now()->subDays(6)->toDateString(), $today], $this->reports()->resolvePreset('7d', null, null));
        $this->assertSame([now()->subDays(29)->toDateString(), $today], $this->reports()->resolvePreset('30d', null, null));
        $this->assertSame([now()->startOfMonth()->toDateString(), $today], $this->reports()->resolvePreset('mtd', null, null));
        $this->assertSame(['2026-01-01', '2026-01-31'], $this->reports()->resolvePreset('custom', '2026-01-01', '2026-01-31'));
        $this->assertSame(['2026-01-01', null], $this->reports()->resolvePreset(null, '2026-01-01', null));
    }

    public function test_the_endpoints_apply_presets_and_filters_and_serve_csv_and_excel(): void
    {
        $this->delivered('cod');
        $this->delivered('wallet');
        $old = $this->delivered();
        DB::table('ecommerce_sub_orders')->where('id', $old->id)->update(['created_at' => now()->subDays(20)]);
        $this->admin();

        $today = $this->getJson('/ecommerce/admin/reports/data?report=orders&preset=today')->assertOk();
        $this->assertCount(2, $today->json('rows'));
        $this->assertSame(500, $today->json('preview_limit'));

        $month = $this->getJson('/ecommerce/admin/reports/data?report=orders&preset=30d&payment=cod')->assertOk();
        $this->assertCount(1, $month->json('rows'));

        $this->getJson('/ecommerce/admin/reports/data?report=orders&payment=bitcoin')->assertStatus(422);
        $this->getJson('/ecommerce/admin/reports/data?report=orders&status=nonsense')->assertStatus(422);
        $this->getJson('/ecommerce/admin/reports/data?report=nonsense')->assertStatus(422);
        $this->getJson('/ecommerce/admin/reports/data?report=finance&preset=7d')->assertOk()->assertJsonPath('columns.11.key', 'net_commission');

        $csv = $this->get('/ecommerce/admin/reports/export?report=orders&preset=30d')->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('Seller share', $csv->streamedContent());

        $xlsx = $this->get('/ecommerce/admin/reports/export?report=finance&preset=30d&format=xlsx')->assertOk();
        $this->assertStringContainsString('.xlsx', $xlsx->headers->get('Content-Disposition'));
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('Content-Type'));
    }

    public function test_the_excel_sheet_has_headings_rows_and_no_live_formulas(): void
    {
        $columns = [['key' => 'seller', 'label' => 'Seller'], ['key' => 'total', 'label' => 'Total']];
        $export = new ReportExport('Orders / 1?', $columns, [['seller' => '=HYPERLINK("http://x")', 'total' => 10.5], ['seller' => 'Acme', 'total' => 3]]);

        $this->assertSame(['Seller', 'Total'], $export->headings());
        $this->assertSame([["'=HYPERLINK(\"http://x\")", 10.5], ['Acme', 3]], $export->array());
        $this->assertSame('Orders   1 ', $export->title(), 'sheet names cannot hold slashes or question marks');
        $this->assertLessThanOrEqual(31, mb_strlen((new ReportExport(str_repeat('x', 80), [], []))->title()));
    }
}
