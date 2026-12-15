<?php

namespace Tests\Feature\Ecommerce;

use App\Services\UnifiedCustomerOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marketplace orders in the customer's combined order history. The change touches the shared service, so this also
 * pins what the other three verticals contribute: same rows, same order, same pending-payment exclusion.
 */
class UnifiedHistoryTest extends EcommerceReturnTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['food_orders', 'grocery_orders', 'pharmacy_orders'] as $table) {
            Schema::create($table, function ($t) {
                $t->string('id')->primary();
                $t->unsignedInteger('user_id');
                $t->string('status');
                $t->timestamp('created_at')->nullable();
            });
        }
    }

    private function legacy(string $table, string $id, int $userId, string $status, string $at): void
    {
        DB::table($table)->insert(['id' => $id, 'user_id' => $userId, 'status' => $status, 'created_at' => $at]);
    }

    /** @return list<string> "vertical:id" in the order the history shows them */
    private function union(): array
    {
        $m = new \ReflectionMethod(UnifiedCustomerOrderService::class, 'buildUnionQuery');
        $m->setAccessible(true);

        return $m->invoke(app(UnifiedCustomerOrderService::class), $this->user)->get()->map(fn ($r) => "{$r->vertical}:{$r->id}")->all();
    }

    public function test_the_union_holds_all_four_verticals_newest_first_and_only_the_customers_own(): void
    {
        $order = $this->place('cod', 1);
        DB::table('ecommerce_orders')->where('id', $order->id)->update(['created_at' => '2026-10-10 12:00:00']);

        $this->legacy('food_orders', 'f1', $this->user->id, 'delivered', '2026-10-09 12:00:00');
        $this->legacy('grocery_orders', 'g1', $this->user->id, 'delivered', '2026-10-11 12:00:00');
        $this->legacy('pharmacy_orders', 'p1', $this->user->id, 'delivered', '2026-10-08 12:00:00');
        $this->legacy('pharmacy_orders', 'p2', $this->user->id, 'pending_payment', '2026-10-12 12:00:00'); // still hidden
        $this->legacy('food_orders', 'f2', $this->user->id + 99, 'delivered', '2026-10-13 12:00:00');     // someone else's

        $this->assertSame(['grocery:g1', "ecommerce:{$order->id}", 'food:f1', 'pharmacy:p1'], $this->union());
    }

    public function test_a_marketplace_order_comes_through_with_its_seller_shares_and_the_vertical_tag(): void
    {
        $order = $this->place('cod', 2);

        $result = app(UnifiedCustomerOrderService::class)->paginateForUser($this->user);

        $this->assertCount(1, $result['data']);
        $row = $result['data'][0];
        $this->assertSame('ecommerce', $row['vertical']);
        $this->assertSame($order->id, $row['id']);
        $this->assertSame($order->order_no, $row['order_no']);
        $this->assertSame('processing', $row['status']);
        $this->assertNotEmpty($row['sub_orders'][0]['items']);
        $this->assertSame(1, $result['meta']['total']);
    }

    public function test_an_unpaid_online_order_is_listed_so_it_can_be_paid_or_seen_cancelled(): void
    {
        $order = $this->place('online', 1);

        $row = app(UnifiedCustomerOrderService::class)->paginateForUser($this->user)['data'][0];

        $this->assertSame($order->id, $row['id']);
        $this->assertSame('awaiting_payment', $row['status']);
        $this->assertTrue($row['payment_due']);
    }

    public function test_paging_walks_every_order_once_newest_first(): void
    {
        $ids = [];
        foreach (range(1, 3) as $i) {
            $o = $this->place('cod', 1);
            DB::table('ecommerce_orders')->where('id', $o->id)->update(['created_at' => "2026-10-0{$i} 10:00:00"]);
            $ids[] = $o->id;
        }

        $svc = app(UnifiedCustomerOrderService::class);
        $first = $svc->paginateForUser($this->user, 1, 2);
        $second = $svc->paginateForUser($this->user, 2, 2);

        $this->assertSame([$ids[2], $ids[1]], array_column($first['data'], 'id'));
        $this->assertSame([$ids[0]], array_column($second['data'], 'id'));
        $this->assertTrue($first['meta']['has_more']);
        $this->assertFalse($second['meta']['has_more']);
    }

    public function test_another_customers_marketplace_orders_never_appear(): void
    {
        $this->place('cod', 1);
        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve', 'mobile' => '8'.random_int(1000000, 9999999)]));

        $this->assertSame([], app(UnifiedCustomerOrderService::class)->paginateForUser($other)['data']);
    }

    /** Writes the combined-history row the customer app's contract test reads (ECOMMERCE_DUMP_FIXTURES=<dir>). */
    public function test_dump_history_fixture(): void
    {
        $dir = getenv('ECOMMERCE_DUMP_FIXTURES');
        if (! $dir) {
            $this->markTestSkipped('Set ECOMMERCE_DUMP_FIXTURES to write fixtures.');
        }
        $this->place('cod', 2);
        $page = app(UnifiedCustomerOrderService::class)->paginateForUser($this->user);
        @mkdir($dir, 0777, true);
        file_put_contents("{$dir}/customer_history_ecommerce.json", json_encode(['success' => true] + $page, JSON_PRETTY_PRINT));
        $this->assertSame('ecommerce', $page['data'][0]['vertical']);
    }
}
