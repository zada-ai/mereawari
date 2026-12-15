<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Services\EcommerceCartService;

/**
 * The hot endpoints must not run more queries when there is more data: each is measured with a little data and with
 * several times as much, and the counts must match. A query inside a loop shows up here as a difference.
 */
class QueryCountTest extends EcommerceReturnTestCase
{
    /** Queries a request runs, ignoring the transaction bookkeeping. */
    private function queries(callable $request): int
    {
        $request();   // warm-up: the first call also builds per-request caches (current seller, settings)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        $count = collect(DB::getQueryLog())->filter(fn ($q) => ! preg_match('/^(savepoint|release savepoint|rollback to savepoint|begin|commit)/i', $q['query']))->count();
        DB::disableQueryLog();

        return $count;
    }

    private function seller(): void
    {
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->seller->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($this->seller->user_id));
    }

    private function admin(): void
    {
        $admin = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Admin']));
        Sanctum::actingAs($admin);
        $this->withoutMiddleware();
    }

    public function test_the_customer_orders_and_returns_lists_do_not_grow_with_the_data(): void
    {
        $first = $this->delivered();
        $this->returns()->request($this->user, $first->id, $this->lines(1), 'defective', null, ['p.jpg']);
        Sanctum::actingAs($this->user);
        $orders = fn () => $this->getJson('/api/v1/ecommerce/orders')->assertOk();
        $returns = fn () => $this->getJson('/api/v1/ecommerce/returns')->assertOk();
        $ordersSmall = $this->queries($orders);
        $returnsSmall = $this->queries($returns);

        for ($i = 0; $i < 3; $i++) {
            $sub = $this->delivered();
            $this->returns()->request($this->user, $sub->id, $this->linesFor($sub, 1), 'defective', null, ['p.jpg']);
        }
        Sanctum::actingAs($this->user);

        $this->assertSame($ordersSmall, $this->queries($orders), 'orders list: queries grew with the number of orders');
        $this->assertSame($returnsSmall, $this->queries($returns), 'returns list: queries grew with the number of returns');
        $this->assertCount(4, $returns()->json('data'));
    }

    public function test_the_order_detail_does_not_grow_with_the_number_of_seller_shares(): void
    {
        $sub = $this->delivered();
        Sanctum::actingAs($this->user);
        $show = fn () => $this->getJson('/api/v1/ecommerce/orders/'.$sub->ecommerce_order_id)->assertOk();
        $one = $this->queries($show);

        $other = $this->makeSeller('Second', self::ZONE_A, ['latitude' => 12.91, 'longitude' => 77.61]);
        $extra = \Modules\Ecommerce\Models\EcommerceSubOrder::query()->find($sub->id)->replicate();
        $extra->sub_order_no = $sub->sub_order_no.'-X';
        $extra->ecommerce_store_id = $other->id;
        $extra->save();
        DB::table('ecommerce_sub_order_items')->insert(['ecommerce_sub_order_id' => $extra->id, 'product_name' => 'Mug', 'sku' => 'M', 'unit_price' => 50, 'quantity' => 1, 'tax_amount' => 0, 'line_total' => 50, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame($one, $this->queries($show), 'order detail: queries grew with the number of seller shares');
    }

    public function test_the_seller_inbox_and_order_list_do_not_grow(): void
    {
        $first = $this->delivered();
        $this->returns()->request($this->user, $first->id, $this->lines(1), 'changed_mind', null, []);
        $this->seller();
        $returns = fn () => $this->getJson('/api/v1/ecommerce/store/returns?tab=action')->assertOk();
        $orders = fn () => $this->getJson('/api/v1/ecommerce/store/orders?tab=history')->assertOk();
        $r1 = $this->queries($returns);
        $o1 = $this->queries($orders);

        for ($i = 0; $i < 3; $i++) {
            $sub = $this->delivered();
            $this->returns()->request($this->user, $sub->id, $this->linesFor($sub, 1), 'changed_mind', null, []);
        }
        $this->seller();

        $this->assertSame($r1, $this->queries($returns), 'seller returns inbox grew');
        $this->assertSame($o1, $this->queries($orders), 'seller orders list grew');
        $this->assertCount(4, $returns()->json('data'));
    }

    public function test_the_admin_lists_do_not_grow(): void
    {
        $first = $this->delivered();
        $this->returns()->request($this->user, $first->id, $this->lines(1), 'defective', null, ['p.jpg']);
        $this->admin();
        $returns = fn () => $this->getJson('/ecommerce/admin/returns/list?status=')->assertOk();
        $orders = fn () => $this->getJson('/ecommerce/admin/orders/list?status=')->assertOk();
        [$r1, $o1] = [$this->queries($returns), $this->queries($orders)];

        for ($i = 0; $i < 3; $i++) {
            $sub = $this->delivered();
            $this->returns()->request($this->user, $sub->id, $this->linesFor($sub, 1), 'defective', null, ['p.jpg']);
        }

        $this->assertSame($r1, $this->queries($returns), 'admin returns queue grew');
        $this->assertSame($o1, $this->queries($orders), 'admin orders list grew');
    }

    public function test_the_cart_and_checkout_quote_do_not_grow_with_the_number_of_lines(): void
    {
        $variants = [];
        foreach (['Mug' => 50, 'Cap' => 30, 'Belt' => 70] as $name => $price) {
            $variants[$name] = $this->liveProduct($this->seller, \Modules\Ecommerce\Models\EcommerceCategory::query()->value('id'), $name, $price, ['One' => 9])->variants->first()->id;
        }
        $carts = app(EcommerceCartService::class);
        $carts->addItem($this->user, $this->variant()->id, 1, self::ZONE_A);
        Sanctum::actingAs($this->user);
        $headers = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];
        $cart = fn () => $this->getJson('/api/v1/ecommerce/cart', $headers)->assertOk();
        $quote = fn () => $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->assertOk();
        [$c1, $q1] = [$this->queries($cart), $this->queries($quote)];

        foreach ($variants as $id) {
            $carts->addItem($this->user, $id, 1, self::ZONE_A);
        }
        Sanctum::actingAs($this->user);

        $this->assertSame($c1, $this->queries($cart), 'cart grew with the number of lines');
        $this->assertSame($q1, $this->queries($quote), 'checkout quote grew with the number of lines');
        $this->assertCount(4, $cart()->json('data.groups.0.items'));
    }

    public function test_browsing_does_not_grow_with_the_number_of_products(): void
    {
        $category = \Modules\Ecommerce\Models\EcommerceCategory::query()->value('id');
        $headers = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];
        $list = fn () => $this->getJson('/api/v1/ecommerce/products', $headers)->assertOk();
        $home = fn () => $this->getJson('/api/v1/ecommerce/home', $headers)->assertOk();
        [$l1, $h1] = [$this->queries($list), $this->queries($home)];

        foreach (['Mug', 'Cap', 'Belt', 'Scarf', 'Socks'] as $name) {
            $this->liveProduct($this->seller, $category, $name, 100, ['M' => 20]);   // same shape as the first product
        }

        $this->assertSame($l1, $this->queries($list), 'product listing grew with the number of products');
        $this->assertSame($h1, $this->queries($home), 'home grew with the number of products');
        $this->assertGreaterThanOrEqual(6, count($list()->json('data')));
    }
}
