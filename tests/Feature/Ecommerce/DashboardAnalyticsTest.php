<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Services\EcommerceDashboardAnalyticsService;
use Modules\Ecommerce\Services\EcommerceOrderService;

/**
 * The marketplace dashboard: every figure ties to the seller shares, returns and driver cash behind it, the previous
 * period is the same length right before, filters narrow everything, and the page does not run more queries as data grows.
 */
class DashboardAnalyticsTest extends EcommerceReturnTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::table('zones')->where('id', self::ZONE_A)->update(['name' => 'North']);
    }

    private function dash(array $input = []): array
    {
        return app(EcommerceDashboardAnalyticsService::class)->build($input + ['preset' => '7d']);
    }

    private function admin(): void
    {
        Sanctum::actingAs(\App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Admin'])));
        $this->withoutMiddleware();
    }

    // ------------------------------------------------------------------ headline numbers

    public function test_the_kpis_tie_to_the_shares_and_compare_with_the_period_before(): void
    {
        $a = $this->delivered();
        $b = $this->delivered('cod');
        $cancelled = $this->place('wallet', 1);
        app(EcommerceOrderService::class)->cancelByCustomer($cancelled->subOrders[0]->id, $this->user);
        $old = $this->delivered();
        DB::table('ecommerce_sub_orders')->where('id', $old->id)->update(['created_at' => now()->subDays(9)]);   // in the previous 7 days

        $k = $this->dash()['kpis'];

        $this->assertSame(3, $k['period_orders']);
        $this->assertEquals($a->total + $b->total, $k['period_gmv'], 'the cancelled share is not GMV');
        $this->assertEquals(round(($a->total + $b->total) / 2, 2), $k['aov']);
        $this->assertEquals($a->commission_amount + $b->commission_amount, $k['period_commission']);
        $this->assertEquals(round(1 / 3 * 100, 1), $k['cancellation_rate']);
        $this->assertSame(1, $k['period_orders_prior']);
        $this->assertEquals($old->total, $k['period_gmv_prior']);
        $this->assertSame(3, $k['today_orders']);
        $this->assertSame(0, $k['today_orders_prior']);
        $this->assertSame(1, $k['active_sellers']);
    }

    public function test_the_previous_period_is_as_long_as_the_period_and_right_before_it(): void
    {
        $seven = $this->dash(['preset' => '7d'])['period'];
        $this->assertSame(now()->subDays(6)->toDateString(), $seven['from']);
        $this->assertSame(now()->subDays(13)->toDateString(), $seven['prior_from']);
        $this->assertSame(now()->subDays(7)->toDateString(), $seven['prior_to']);

        $custom = $this->dash(['preset' => 'custom', 'date_from' => '2026-10-10', 'date_to' => '2026-10-14'])['period'];
        $this->assertSame('2026-10-05', $custom['prior_from']);
        $this->assertSame('2026-10-09', $custom['prior_to']);

        $mtd = $this->dash(['preset' => 'mtd'])['period'];
        $this->assertSame(now()->startOfMonth()->toDateString(), $mtd['from']);

        $today = $this->dash(['preset' => 'today'])['period'];
        $this->assertSame(now()->subDay()->toDateString(), $today['prior_from']);
        $this->assertSame('7d', $this->dash(['preset' => 'garbage'])['period']['preset']);
    }

    public function test_the_daily_trend_covers_every_day_and_adds_up(): void
    {
        $a = $this->delivered();
        $b = $this->delivered();
        DB::table('ecommerce_sub_orders')->where('id', $b->id)->update(['created_at' => now()->subDays(2)]);

        $daily = $this->dash()['trends']['daily'];

        $this->assertCount(7, $daily);
        $this->assertSame(now()->subDays(6)->toDateString(), $daily[0]['day']);
        $this->assertSame(2, array_sum(array_column($daily, 'orders_count')));
        $this->assertEquals($a->total + $b->total, array_sum(array_column($daily, 'gmv')));
        $this->assertSame(0, $daily[0]['orders_count'], 'a quiet day is a zero, not a gap');
    }

    // ------------------------------------------------------------------ attention and funnel

    public function test_attention_lists_only_what_needs_a_person_and_the_funnel_counts_open_shares(): void
    {
        $late = $this->place('cod', 1)->subOrders[0];
        DB::table('ecommerce_sub_orders')->where('id', $late->id)->update(['seller_confirm_by' => now()->subHour()]);
        $confirmed = $this->place('cod', 1)->subOrders[0];
        app(EcommerceOrderService::class)->confirm($confirmed->id, $this->seller->id);
        $stuck = $this->delivered();
        DB::table('ecommerce_sub_orders')->where('id', $stuck->id)->update(['status' => 'delivery_failed']);

        $att = $this->dash()['attention'];

        $this->assertSame(1, $att['late_confirm_count']);
        $this->assertSame(1, $att['delivery_trouble_count']);
        $keys = array_column($att['items'], 'key');
        $this->assertContains('late_confirm', $keys);
        $this->assertContains('delivery_trouble', $keys);
        $this->assertNotContains('refunds', $keys, 'a zero is not listed');
        $funnel = array_column($att['open_orders_by_status'], 'count', 'status');
        $this->assertSame(1, $funnel['placed']);
        $this->assertSame(1, $funnel['seller_confirmed']);
        $this->assertSame(2, $att['open_orders_total']);
    }

    // ------------------------------------------------------------------ mixes and rankings

    public function test_status_and_payment_mix_top_products_sellers_zones_and_hours(): void
    {
        $a = $this->delivered('wallet');
        $b = $this->delivered('cod');
        $c = $this->place('cod', 1);
        app(EcommerceOrderService::class)->cancelByCustomer($c->subOrders[0]->id, $this->user);
        $d = $this->dash();

        $status = array_column($d['status_breakdown'], 'count', 'status');
        $this->assertSame(2, $status['delivered']);
        $this->assertSame(1, $status['cancelled']);

        $pay = array_column($d['payment_mix'], null, 'key');
        $this->assertSame('Wallet', $pay['wallet']['label']);
        $this->assertSame(1, $pay['wallet']['count']);
        $this->assertSame(1, $pay['cod']['count'], 'the cancelled cash order is not counted');

        $products = array_column($d['top_products'], null, 'name');
        $this->assertSame(4, $products['Tee']['quantity']);
        $this->assertEquals(400, $products['Tee']['revenue']);

        $this->assertSame('One', $d['top_sellers'][0]['name']);
        $this->assertSame(3, $d['top_sellers'][0]['orders_count']);
        $this->assertEquals(round(1 / 3 * 100, 1), $d['top_sellers'][0]['cancel_rate']);
        $this->assertEquals($a->total + $b->total, $d['top_sellers'][0]['gmv']);

        $this->assertSame('North', $d['zones'][0]['name']);
        $this->assertEquals($a->total + $b->total, $d['zones'][0]['gmv']);

        $this->assertCount(24, $d['peak_hours']);
        $this->assertSame(3, array_sum(array_column($d['peak_hours'], 'orders_count')));
        $this->assertSame((int) now()->format('G'), array_search(3, array_column($d['peak_hours'], 'orders_count')));
    }

    public function test_recent_orders_newest_first_with_seller_and_customer(): void
    {
        $this->delivered();
        $latest = $this->place('cod', 1)->subOrders[0];

        $recent = $this->dash()['recent_orders'];

        $this->assertSame($latest->sub_order_no, $recent[0]['order_no']);
        $this->assertSame('One', $recent[0]['store_name']);
        $this->assertSame('Placed', $recent[0]['status_label']);
        $this->assertCount(2, $recent);
    }

    public function test_an_unpaid_share_is_not_an_order_yet(): void
    {
        $this->delivered();
        $unpaid = $this->place('cod', 1)->subOrders[0];
        DB::table('ecommerce_sub_orders')->where('id', $unpaid->id)->update(['status' => 'pending_payment']);

        $d = $this->dash();

        $this->assertCount(1, $d['recent_orders']);
    }

    public function test_new_and_returning_customers(): void
    {
        $this->delivered();
        $eve = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve', 'mobile' => '7']));
        $this->assertSame(['new' => 1, 'returning' => 0], $this->dash()['customers']);

        // the same customer's first order was long before the period: now they are returning
        DB::table('ecommerce_orders')->update(['created_at' => now()->subDays(40)]);
        $sub = $this->delivered();
        $this->assertSame(['new' => 0, 'returning' => 1], $this->dash()['customers']);
        $this->assertNotNull($eve);
        $this->assertNotNull($sub);
    }

    // ------------------------------------------------------------------ reasons and speed

    public function test_cancel_reasons_and_return_reasons(): void
    {
        $a = $this->place('wallet', 1);
        app(EcommerceOrderService::class)->cancelByCustomer($a->subOrders[0]->id, $this->user);
        $b = $this->place('wallet', 1);
        app(EcommerceOrderService::class)->reject($b->subOrders[0]->id, $this->seller->id, 'Out of stock');
        $d = $this->delivered();
        $this->returns()->request($this->user, $d->id, $this->linesFor($d, 1), 'defective', null, ['p.jpg']);

        $x = $this->dash();

        $reasons = array_column($x['cancel_reasons'], 'tag', 'label');
        $this->assertSame('seller', $reasons['Out of stock']);
        $this->assertCount(2, $x['cancel_reasons']);
        $this->assertSame([['reason' => 'defective', 'fault' => 'seller', 'count' => 1]], $x['return_reasons']);
    }

    public function test_delivery_speed_averages_and_the_slowest_tenth(): void
    {
        $base = now()->subHours(5)->startOfMinute();
        foreach ([[10, 20, 60], [30, 40, 120]] as $i => [$confirm, $pack, $deliver]) {
            $sub = $this->delivered();
            DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update([
                'created_at' => $base, 'confirmed_at' => $base->copy()->addMinutes($confirm), 'packed_at' => $base->copy()->addMinutes($confirm + $pack), 'delivered_at' => $base->copy()->addMinutes($confirm + $pack + $deliver),
            ]);
        }

        $sla = $this->dash()['sla'];

        $this->assertTrue($sla['available']);
        $this->assertSame(2, $sla['delivered']);
        $steps = array_column($sla['steps'], null, 'label');
        $this->assertEquals(20.0, $steps['Order → seller confirmed']['avg_mins']);
        $this->assertEquals(30.0, $steps['Confirmed → packed']['avg_mins']);
        $this->assertEquals(90.0, $steps['Packed → delivered (courier)']['avg_mins']);
        $this->assertEquals(140.0, $steps['Order → delivered (whole trip)']['avg_mins']);
        $this->assertSame(10, $steps['Order → seller confirmed']['p90_mins'], 'with two samples the "slowest tenth" is the lower one: floor((2-1)*0.9)=0');
    }

    public function test_speed_says_so_when_nothing_was_delivered(): void
    {
        $this->place('cod', 1);

        $sla = $this->dash()['sla'];

        $this->assertFalse($sla['available']);
        $this->assertSame([], $sla['steps']);
    }

    public function test_driver_cash_and_deliveries_per_driver(): void
    {
        $cod = $this->dash()['cod'];
        $this->assertArrayHasKey('total_pending', $cod);
        $this->assertArrayHasKey('currency_symbol', $cod);

        $sub = $this->packed('cod');
        $driver = $this->makeDriver(['name' => 'Ravi']);
        $this->claimAndPickUp($sub, $driver);
        $this->assertSame([], $this->dash()['drivers'], 'only delivered shares count');
    }

    // ------------------------------------------------------------------ filters, endpoint, cost

    public function test_filters_narrow_everything(): void
    {
        $this->delivered('wallet');
        $this->delivered('cod');

        $this->assertSame(1, $this->dash(['payment_method' => 'cod'])['kpis']['period_orders']);
        $this->assertSame(2, $this->dash(['seller_id' => $this->seller->id])['kpis']['period_orders']);
        $this->assertSame(0, $this->dash(['seller_id' => 9999])['kpis']['period_orders']);
        $this->assertSame(2, $this->dash(['zone_id' => self::ZONE_A])['kpis']['period_orders']);
        $this->assertSame(0, $this->dash(['zone_id' => self::ZONE_B])['kpis']['period_orders']);
        $this->assertSame(2, $this->dash(['payment_method' => 'bitcoin'])['kpis']['period_orders'], 'an unknown payment filter is ignored');
        $this->assertSame([], $this->dash(['seller_id' => 9999])['top_sellers']);
    }

    public function test_the_page_and_the_json_carry_the_new_payload_and_the_old_health_banner_data(): void
    {
        $this->delivered();
        $this->admin();

        $json = $this->getJson('/ecommerce/admin/dashboard/stats?preset=30d&payment_method=wallet')->assertOk()->json('dashboard');

        $this->assertSame('30d', $json['period']['preset']);
        foreach (['kpis', 'attention', 'trends', 'status_breakdown', 'recent_orders', 'payment_mix', 'top_sellers', 'top_products', 'peak_hours', 'zones', 'customers', 'cod', 'drivers', 'cancel_reasons', 'return_reasons', 'sla', 'counts', 'top_categories', 'filter_options', 'health', 'operations'] as $key) {
            $this->assertArrayHasKey($key, $json, $key);
        }
        $this->assertSame(1, $json['operations']['orders_today']);

        $this->getJson('/ecommerce/admin/dashboard/stats?payment_method=bitcoin')->assertStatus(422);
        $this->getJson('/ecommerce/admin/dashboard/stats?preset=yearly')->assertStatus(422);
    }

    public function test_the_dashboard_runs_the_same_number_of_queries_with_more_data(): void
    {
        $this->delivered();
        $run = function () {
            app(EcommerceDashboardAnalyticsService::class)->build(['preset' => '7d']);
        };
        $run();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        $small = count(DB::getQueryLog());
        DB::disableQueryLog();

        for ($i = 0; $i < 4; $i++) {
            $this->delivered();
            $this->place('cod', 1);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        $big = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($small, $big, 'dashboard queries grew with the number of orders');
    }
}
