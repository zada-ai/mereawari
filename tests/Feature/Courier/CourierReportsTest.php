<?php

namespace Tests\Feature\Courier;

use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierDispute;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierReportsService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

class CourierReportsTest extends CourierTestCase
{
    private const ZONE = '11111111-1111-1111-1111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $this->setting('courier-delivery-addon', '1');
        $this->setting('food_cod_outstanding_limit', '1000');
        \DB::table('zones')->insert(['id' => self::ZONE, 'name' => 'Central', 'active' => true]);
        $this->seedPricing();
        $this->app->instance(CourierZoneResolver::class, new class extends CourierZoneResolver {
            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return '11111111-1111-1111-1111-111111111111';
            }
        });
        \Schema::table('users', function ($t) {
            $t->decimal('rating', 4, 2)->default(0);
            $t->decimal('rating_total', 10, 2)->default(0);
            $t->integer('no_of_ratings')->default(0);
            $t->timestamp('created_at')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
    }

    private function place(string $method = 'cash', ?string $name = null): CourierOrder
    {
        $customer = $this->makeCustomer($method === 'wallet' ? 1000 : 0, $name ?? 'Cara');

        return app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $customer->id, 'payment_method' => $method, 'zone_id' => self::ZONE]);
    }

    private function deliver(CourierOrder $order, $driver = null): CourierOrder
    {
        $driver ??= $this->makeDriver(['name' => 'Asha Rao']);
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        foreach ($claimed->stops->where('type', 'pickup') as $p) {
            $stops->arrive($driver, $p->id);
            $stops->complete($driver, $p->id);
        }
        foreach ($claimed->stops->where('type', 'dropoff') as $d) {
            $stops->arrive($driver, $d->id);
            $stops->complete($driver, $d->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);
        }

        return CourierOrder::find($order->id);
    }

    private function filters(array $extra = []): array
    {
        return app(CourierReportsService::class)->normalizeFilters(array_merge(['preset' => 'today'], $extra));
    }

    private function build(string $type, array $extra = [], ?int $limit = 50): array
    {
        return app(CourierReportsService::class)->build($type, $this->filters($extra), $limit);
    }

    // ---- filters ----------------------------------------------------------------------------

    public function test_presets_and_custom_ranges_become_dates(): void
    {
        $svc = app(CourierReportsService::class);
        $today = now()->toDateString();

        $this->assertSame([$today, $today], [$svc->normalizeFilters(['preset' => 'today'])['date_from'], $svc->normalizeFilters(['preset' => 'today'])['date_to']]);
        $this->assertSame(now()->subDays(6)->toDateString(), $svc->normalizeFilters([])['date_from'], 'the default is the last 7 days');
        $this->assertSame(now()->subDays(29)->toDateString(), $svc->normalizeFilters(['preset' => '30d'])['date_from']);
        $this->assertSame(now()->startOfMonth()->toDateString(), $svc->normalizeFilters(['preset' => 'mtd'])['date_from']);

        $custom = $svc->normalizeFilters(['preset' => 'custom', 'date_from' => '2026-03-10', 'date_to' => '2026-03-02']);
        $this->assertSame(['2026-03-02', '2026-03-10'], [$custom['date_from'], $custom['date_to']], 'a backwards range is turned round');
        $this->assertSame('7d', $svc->normalizeFilters(['preset' => 'bogus'])['preset']);
    }

    // ---- orders -----------------------------------------------------------------------------

    public function test_the_orders_report_lists_jobs_with_totals_over_the_whole_range(): void
    {
        $delivered = $this->deliver($this->place('cash', 'Cara'));
        $open = $this->place('wallet', 'Ben');

        $r = $this->build('orders');

        $this->assertSame(2, $r['total']);
        $this->assertSame(['order_no', 'created_at', 'status'], array_slice(array_column($r['columns'], 'key'), 0, 3));
        $this->assertSame(2, $r['summary']['jobs']);
        $this->assertSame(1, $r['summary']['completed']);
        $this->assertEqualsWithDelta((float) $delivered->total_price, $r['summary']['gmv'], 0.01, 'only delivered value counts');
        $this->assertEqualsWithDelta((float) $delivered->driver_amount, $r['summary']['driver_earnings'], 0.01);

        $byNo = collect($r['rows'])->keyBy('order_no');
        $this->assertSame('Cara', $byNo[$delivered->order_no]['customer']);
        $this->assertSame('Asha Rao', $byNo[$delivered->order_no]['driver']);
        $this->assertSame('Central', $byNo[$delivered->order_no]['zone']);
        $this->assertSame('wallet', $byNo[$open->order_no]['payment_method']);
    }

    public function test_the_preview_limit_shortens_the_rows_but_not_the_totals(): void
    {
        $this->place();
        $this->place();
        $this->place();

        $preview = $this->build('orders', [], 2);
        $full = $this->build('orders', [], null);

        $this->assertCount(2, $preview['rows']);
        $this->assertCount(3, $full['rows']);
        $this->assertSame(3, $preview['total']);
        $this->assertSame($full['summary'], $preview['summary']);
    }

    public function test_filters_narrow_the_orders(): void
    {
        $this->place('cash');
        $this->place('wallet');
        $cancelled = $this->place('cash');
        app(CourierOrderService::class)->cancel($cancelled->fresh(), null, 'customer');

        $this->assertSame(1, $this->build('orders', ['payment_method' => 'wallet'])['total']);
        $this->assertSame(1, $this->build('orders', ['status' => 'cancelled'])['total']);
        $this->assertSame(0, $this->build('orders', ['zone_id' => '99999999-9999-9999-9999-999999999999'])['total']);
        $this->assertSame(3, $this->build('orders', ['zone_id' => self::ZONE])['total']);
    }

    public function test_jobs_outside_the_dates_are_left_out(): void
    {
        $old = $this->place();
        CourierOrder::whereKey($old->id)->update(['created_at' => now()->subDays(40)]);
        $this->place();

        $this->assertSame(1, $this->build('orders', ['preset' => '30d'])['total']);
        $this->assertSame(2, $this->build('orders', ['preset' => 'custom', 'date_from' => now()->subDays(60)->toDateString(), 'date_to' => now()->toDateString()])['total']);
    }

    // ---- finance ----------------------------------------------------------------------------

    public function test_finance_adds_up_by_day(): void
    {
        $a = $this->deliver($this->place());
        $b = $this->deliver($this->place());
        CourierOrder::whereKey($b->id)->update(['created_at' => now()->subDay()]);
        $c = $this->place();
        app(CourierOrderService::class)->cancel($c->fresh(), null, 'customer');

        $r = $this->build('finance', ['preset' => '7d']);

        $this->assertCount(2, $r['rows'], 'one row per day that had jobs');
        $this->assertSame(now()->subDay()->toDateString(), $r['rows'][0]['day']);
        $this->assertSame(3, $r['summary']['jobs']);
        $this->assertSame(2, $r['summary']['completed']);
        $this->assertEqualsWithDelta((float) $a->total_price + (float) $b->total_price, $r['summary']['gmv'], 0.01);
        $this->assertEqualsWithDelta((float) $a->platform_amount + (float) $b->platform_amount, $r['summary']['platform_share'], 0.01);
        $this->assertEqualsWithDelta(array_sum(array_column($r['rows'], 'gmv')), $r['summary']['gmv'], 0.01, 'the totals are the rows added up');
    }

    // ---- drivers ----------------------------------------------------------------------------

    public function test_the_drivers_report_ranks_by_earnings_with_delivered_counts(): void
    {
        $busy = $this->makeDriver(['name' => 'Busy Bee']);
        $quiet = $this->makeDriver(['name' => 'Quiet Qi']);
        $this->deliver($this->place(), $busy);
        $this->deliver($this->place(), $busy);
        $this->deliver($this->place(), $quiet);

        $r = $this->build('drivers');

        $this->assertSame(['Busy Bee', 'Quiet Qi'], array_column($r['rows'], 'driver'));
        $this->assertSame(2, $r['rows'][0]['delivered']);
        $this->assertEquals(100.0, $r['rows'][0]['success_rate']);
        $this->assertSame(2, $r['summary']['drivers']);
        $this->assertSame(3, $r['summary']['delivered']);
        $this->assertGreaterThan($r['rows'][1]['earnings'], $r['rows'][0]['earnings']);
    }

    // ---- payouts, cancellations, problems ---------------------------------------------------

    public function test_the_payouts_report_shows_goods_cash_owed_and_paid(): void
    {
        $a = $this->place();
        $b = $this->place();
        CourierOrder::whereKey($a->id)->update(['cod_amount' => 200, 'cod_payout_amount' => 200, 'cod_payout_status' => 'paid']);
        CourierOrder::whereKey($b->id)->update(['cod_amount' => 100, 'cod_payout_amount' => 100, 'cod_payout_status' => 'held']);
        $this->place(); // no goods cash: not listed

        $r = $this->build('payouts');

        $this->assertSame(2, $r['total']);
        $this->assertEquals(300, $r['summary']['amount']);
        $this->assertEquals(200, $r['summary']['paid']);
        $this->assertEquals(100, $r['summary']['pending']);
    }

    public function test_the_cancellations_report_says_who_and_why(): void
    {
        $mine = $this->place();
        $theirs = $this->place();
        app(CourierOrderService::class)->cancel($mine->fresh(), 'changed_mind', 'customer');
        app(CourierOrderService::class)->cancel($theirs->fresh(), null, 'dispatcher');

        $r = $this->build('cancellations');

        $this->assertSame(2, $r['summary']['cancelled']);
        $this->assertSame(1, $r['summary']['by_customer']);
        $this->assertSame(1, $r['summary']['by_dispatcher']);
        $this->assertSame('changed_mind', collect($r['rows'])->firstWhere('order_no', $mine->order_no)['reason']);
    }

    public function test_the_problems_report_counts_by_outcome_and_sums_refunds(): void
    {
        $o1 = $this->deliver($this->place());
        $o2 = $this->deliver($this->place());
        foreach ([$o1, $o2] as $o) {
            CourierDispute::query()->create([
                'courier_order_id' => $o->id, 'user_id' => $o->user_id, 'driver_id' => $o->claimed_by_driver_id,
                'reason_code' => 'damaged', 'status' => 'open', 'amount_requested_max' => $o->total_price,
            ]);
        }
        $svc = app(\Modules\Courier\Services\CourierDisputeService::class);
        $svc->approve(CourierDispute::query()->where('courier_order_id', $o1->id)->first(), 30, false, null, 1);
        $svc->reject(CourierDispute::query()->where('courier_order_id', $o2->id)->first(), 'No damage visible', 1);

        $r = $this->build('problems');

        $this->assertSame(2, $r['summary']['reports']);
        $this->assertSame(1, $r['summary']['approved']);
        $this->assertSame(1, $r['summary']['declined']);
        $this->assertEquals(30, $r['summary']['refunded']);
        $this->assertSame(['approved', 'declined'], collect($r['rows'])->pluck('status')->sort()->values()->all());
        $this->assertCount(1, $this->build('problems', ['status' => 'approved'])['rows']);
    }

    // ---- the endpoints ----------------------------------------------------------------------

    public function test_the_data_endpoint_returns_the_report_and_refuses_unknown_types(): void
    {
        $this->withoutMiddleware();
        Sanctum::actingAs($this->makeCustomer(0, 'Admin'));
        $this->deliver($this->place());

        $this->getJson('/courier/admin/reports/data?type=orders&preset=today')->assertOk()
            ->assertJsonPath('type', 'orders')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.completed', 1)
            ->assertJsonPath('columns.0.key', 'order_no');
        $this->getJson('/courier/admin/reports/data?type=bogus')->assertStatus(422);
        $this->getJson('/courier/admin/reports/data')->assertStatus(422);
    }

    public function test_csv_export_has_a_heading_line_and_every_row_not_just_the_preview(): void
    {
        $this->withoutMiddleware();
        Sanctum::actingAs($this->makeCustomer(0, 'Admin'));
        $orders = [$this->place(), $this->place(), $this->place()];

        $res = $this->post('/courier/admin/reports/export', ['type' => 'orders', 'preset' => 'today', 'file_format' => 'csv']);

        $res->assertOk();
        $csv = file_get_contents($res->baseResponse->getFile()->getPathname());
        $lines = array_values(array_filter(preg_split('/\r?\n/', trim($csv))));
        $this->assertCount(4, $lines, 'one heading and three jobs');
        $this->assertStringContainsString('Order', $lines[0]);
        $this->assertStringContainsString('Driver earns', $lines[0]);
        foreach ($orders as $o) {
            $this->assertStringContainsString($o->order_no, $csv);
        }
        $this->assertStringContainsString('courier-orders-', $res->headers->get('content-disposition'));
    }

    public function test_excel_and_pdf_exports_download_and_a_bad_format_is_refused(): void
    {
        $this->withoutMiddleware();
        Sanctum::actingAs($this->makeCustomer(0, 'Admin'));
        $this->deliver($this->place());

        $xlsx = $this->post('/courier/admin/reports/export', ['type' => 'finance', 'preset' => 'today', 'file_format' => 'xlsx']);
        $xlsx->assertOk();
        $this->assertStringContainsString('.xlsx', $xlsx->headers->get('content-disposition'));

        $pdf = $this->post('/courier/admin/reports/export', ['type' => 'drivers', 'preset' => 'today', 'file_format' => 'pdf']);
        $pdf->assertOk();
        $this->assertStringContainsString('.pdf', $pdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->postJson('/courier/admin/reports/export', ['type' => 'orders', 'file_format' => 'doc'])->assertStatus(422);
    }

    public function test_the_page_props_list_the_report_types(): void
    {
        $page = app(\Modules\Courier\Http\Controllers\Admin\CourierReportsController::class)->index(\Illuminate\Http\Request::create('/courier/admin/reports', 'GET', ['type' => 'drivers']));
        $props = (new \ReflectionProperty($page, 'props'))->getValue($page);

        $this->assertSame('drivers', $props['initialType']);
        $this->assertSame(['orders', 'finance', 'drivers', 'payouts', 'cancellations', 'problems'], array_column($props['types']->all(), 'key'));
        $this->assertSame('7d', $props['filters']['preset']);
    }
}
