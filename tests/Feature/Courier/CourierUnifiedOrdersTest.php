<?php

namespace Tests\Feature\Courier;

use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;

/** Parcel jobs in the customer's combined order history (Home's Recent Orders and the Orders tab). */
class CourierUnifiedOrdersTest extends CourierTestCase
{
    use MakesReturnJobs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('food_cod_outstanding_limit', '1000');
        // The other verticals' tables are not part of the courier test schema: empty stand-ins.
        foreach (['food_orders', 'grocery_orders', 'pharmacy_orders', 'ecommerce_orders'] as $table) {
            Schema::create($table, function ($t) {
                $t->string('id')->primary();
                $t->unsignedInteger('user_id');
                $t->string('status')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
    }

    private function job($user, array $extra = []): CourierOrder
    {
        return app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $user->id, 'payment_method' => 'cash'] + $extra);
    }

    private function history(array $query = []): array
    {
        return $this->getJson('/api/v1/orders?'.http_build_query($query))->assertOk()->json();
    }

    public function test_an_app_that_asks_for_parcels_sees_its_own_jobs_newest_first_as_courier_rows(): void
    {
        $me = $this->makeCustomer();
        $first = $this->job($me);
        $second = $this->job($me);
        CourierOrder::whereKey($first->id)->update(['created_at' => now()->subDay()]);
        $this->job($this->makeCustomer()); // someone else's
        Sanctum::actingAs($me);

        $res = $this->history(['include_courier' => 1]);

        $this->assertSame([$second->id, $first->id], array_column($res['data'], 'id'));
        $this->assertSame(['courier', 'courier'], array_column($res['data'], 'vertical'));
        $row = $res['data'][0];
        $this->assertSame($second->order_no, $row['order_no']);
        $this->assertSame('searching', $row['stage']);
        $this->assertTrue($row['is_active']);
        $this->assertFalse($row['is_return']);
        $this->assertEquals($second->total_price, $row['total_price']);
        $this->assertSame(1, $row['parcel_count']);
        $this->assertNotEmpty($row['pickup_address']);
        $this->assertSame(2, $res['meta']['total']);
    }

    public function test_an_older_app_that_does_not_ask_never_sees_a_parcel_row(): void
    {
        // A build that predates courier rows would read an unknown type as a grocery order and fail to parse it.
        $me = $this->makeCustomer();
        $this->job($me);
        Sanctum::actingAs($me);

        $this->assertSame([], $this->history()['data']);
        $this->assertSame([], $this->history(['include_courier' => 0])['data']);
        $this->assertSame(0, $this->history()['meta']['total']);
    }

    public function test_marketplace_deliveries_are_left_to_their_own_order_row(): void
    {
        $me = $this->makeCustomer();
        $this->job($me, ['payment_method' => 'platform_funded', 'source_type' => 'ecommerce', 'source_id' => 'sub-1']);
        $plain = $this->job($me);
        Sanctum::actingAs($me);

        $this->assertSame([$plain->id], array_column($this->history(['include_courier' => 1])['data'], 'id'));
    }

    public function test_a_return_job_is_its_own_row_labelled_with_the_job_it_belongs_to(): void
    {
        $this->setting('courier_return_enabled', '1');
        $me = $this->makeCustomer();
        $parent = $this->attempt($this->job($me), $this->makeDriver());
        $return = $this->returnJob($parent);
        Sanctum::actingAs($me);

        $rows = collect($this->history(['include_courier' => 1])['data'])->keyBy('id');

        $this->assertCount(2, $rows);
        $this->assertFalse($rows[$parent->id]['is_return']);
        $this->assertTrue($rows[$return->id]['is_return']);
        $this->assertSame($parent->order_no, $rows[$return->id]['return_of']['order_no']);
        $this->assertSame($parent->id, $rows[$return->id]['return_of']['id']);
    }

    public function test_closed_jobs_show_their_end_state_and_paging_works(): void
    {
        $me = $this->makeCustomer();
        $done = $this->attempt($this->job($me), $this->makeDriver(), [null]);
        foreach (range(1, 3) as $_) {
            $this->job($me);
        }
        Sanctum::actingAs($me);

        $page1 = $this->history(['include_courier' => 1, 'per_page' => 2]);
        $page2 = $this->history(['include_courier' => 1, 'per_page' => 2, 'page' => 2]);

        $this->assertCount(2, $page1['data']);
        $this->assertTrue($page1['meta']['has_more']);
        $this->assertSame(4, $page1['meta']['total']);
        $all = collect(array_merge($page1['data'], $page2['data']))->keyBy('id');
        $this->assertSame('delivered', $all[$done->id]['stage']);
        $this->assertFalse($all[$done->id]['is_active']);
    }

    public function test_the_other_verticals_are_unchanged_by_the_new_parameter(): void
    {
        \DB::table('food_orders')->insert(['id' => 'f1', 'user_id' => 1, 'status' => 'pending_payment', 'created_at' => now()]);
        $me = $this->makeCustomer();
        $this->job($me);
        Sanctum::actingAs($me);

        // A pending-payment food order stays hidden (and is another user's here); only the parcel shows.
        $this->assertSame(['courier'], array_unique(array_column($this->history(['include_courier' => 1])['data'], 'vertical')));
    }
}
