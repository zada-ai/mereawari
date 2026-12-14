<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceProductVariant;

/**
 * Q5: the customer's invoice link, "buy it again", and rating the delivery.
 */
class OrderExtrasTest extends EcommerceReturnTestCase
{
    private const H = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];

    private function deliveredOrder(): \Modules\Ecommerce\Models\EcommerceSubOrder
    {
        $sub = $this->delivered();
        Sanctum::actingAs($this->user);

        return $sub;
    }

    // ------------------------------------------------------------------ rate the delivery

    public function test_the_customer_rates_the_delivery_once_and_the_order_shows_it(): void
    {
        $sub = $this->deliveredOrder();
        $oid = $sub->ecommerce_order_id;

        $before = $this->getJson("/api/v1/ecommerce/orders/{$oid}")->assertOk()->json('data.sub_orders.0');
        $this->assertTrue($before['can_rate_delivery']);
        $this->assertNull($before['delivery_rating']);

        $res = $this->postJson("/api/v1/ecommerce/orders/{$oid}/sub-orders/{$sub->id}/delivery-rating", ['rating' => 4, 'comment' => ' quick ', 'tags' => ['on_time', 'junk', 'on_time']])->assertOk()->json('data.sub_orders.0');
        $this->assertSame(['rating' => 4, 'comment' => 'quick', 'tags' => ['on_time']], $res['delivery_rating'], 'trimmed, unknown tags dropped, once each');
        $this->assertFalse($res['can_rate_delivery']);

        $this->postJson("/api/v1/ecommerce/orders/{$oid}/sub-orders/{$sub->id}/delivery-rating", ['rating' => 5])->assertStatus(409)->assertJsonPath('error_code', 'already_rated');
        $this->assertSame(1, DB::table('ecommerce_delivery_ratings')->count());
        $this->assertSame(4, (int) DB::table('ecommerce_delivery_ratings')->value('rating'), 'the first rating stands');
    }

    public function test_only_a_delivered_package_of_your_own_within_the_week_can_be_rated(): void
    {
        $open = $this->place('cod', 1)->subOrders[0];
        $sub = $this->deliveredOrder();
        $oid = $sub->ecommerce_order_id;

        $this->postJson("/api/v1/ecommerce/orders/{$open->ecommerce_order_id}/sub-orders/{$open->id}/delivery-rating", ['rating' => 5])->assertStatus(409)->assertJsonPath('error_code', 'not_delivered');
        foreach ([0, 6, 'x'] as $bad) {
            $this->postJson("/api/v1/ecommerce/orders/{$oid}/sub-orders/{$sub->id}/delivery-rating", ['rating' => $bad])->assertStatus(422);
        }

        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['delivered_at' => now()->subDays(8)]);
        $this->assertFalse($this->getJson("/api/v1/ecommerce/orders/{$oid}")->json('data.sub_orders.0.can_rate_delivery'));
        $this->postJson("/api/v1/ecommerce/orders/{$oid}/sub-orders/{$sub->id}/delivery-rating", ['rating' => 5])->assertStatus(409)->assertJsonPath('error_code', 'rating_closed');

        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        Sanctum::actingAs($other);
        $this->postJson("/api/v1/ecommerce/orders/{$oid}/sub-orders/{$sub->id}/delivery-rating", ['rating' => 5])->assertNotFound();
        $this->assertSame(0, DB::table('ecommerce_delivery_ratings')->count());
    }

    public function test_the_rating_moves_the_couriers_average(): void
    {
        Schema::table('users', function ($t) {
            $t->decimal('rating', 5, 2)->default(0);
            $t->decimal('rating_total', 10, 2)->default(0);
            $t->integer('no_of_ratings')->default(0);
            $t->timestamp('updated_at')->nullable();
        });
        $sub = $this->deliveredOrder();
        $driverId = (int) DB::table('courier_orders')->where('id', $sub->courier_order_id)->value('claimed_by_driver_id');
        $this->assertGreaterThan(0, $driverId);
        $driverUser = DB::table('users')->insertGetId(['name' => 'Ravi']);
        DB::table('drivers')->where('id', $driverId)->update(['user_id' => $driverUser]);

        $this->postJson("/api/v1/ecommerce/orders/{$sub->ecommerce_order_id}/sub-orders/{$sub->id}/delivery-rating", ['rating' => 4])->assertOk();

        $u = DB::table('users')->find($driverUser);
        $this->assertEquals([4.0, 1, 4.0], [(float) $u->rating_total, (int) $u->no_of_ratings, (float) $u->rating]);
        $this->assertSame($driverId, (int) DB::table('ecommerce_delivery_ratings')->value('driver_id'));
    }

    // ------------------------------------------------------------------ buy it again

    public function test_buy_again_puts_the_items_back_in_the_cart(): void
    {
        $sub = $this->deliveredOrder();   // 2 x Tee, 3 x Odd
        $oid = $sub->ecommerce_order_id;

        $r = $this->postJson("/api/v1/ecommerce/orders/{$oid}/buy-again", [], self::H)->assertOk()->json('data');

        $this->assertSame(['Tee (M)', 'Odd (X)'], array_column($r['added'], 'name'));
        $this->assertSame([2, 3], array_column($r['added'], 'quantity'));
        $this->assertSame([], $r['skipped']);
        $this->assertSame(5, $r['cart_item_count']);
        $this->assertSame(5, (int) DB::table('ecommerce_cart_items')->sum('quantity'));
    }

    public function test_what_cannot_be_bought_now_is_named_and_left_out_and_a_short_stock_adds_what_is_left(): void
    {
        $sub = $this->deliveredOrder();
        $oid = $sub->ecommerce_order_id;
        $tee = EcommerceProductVariant::query()->where('sku', 'like', 'TEE%')->first();
        $odd = EcommerceProductVariant::query()->where('sku', 'like', 'ODD%')->first();
        DB::table('ecommerce_product_variants')->where('id', $tee->id)->update(['is_active' => false]);
        DB::table('ecommerce_product_variants')->where('id', $odd->id)->update(['stock_qty' => 2, 'reserved_qty' => 0]);

        $r = $this->postJson("/api/v1/ecommerce/orders/{$oid}/buy-again", [], self::H)->assertOk()->json('data');

        $this->assertSame(['Tee (M)'], array_column($r['skipped'], 'name'));
        $this->assertStringContainsString('not available', $r['skipped'][0]['reason']);
        $this->assertSame([['name' => 'Odd (X)', 'quantity' => 2, 'requested' => 3]], $r['added'], 'two left of the three it was bought with');
        $this->assertSame(2, $r['cart_item_count']);
    }

    public function test_a_removed_product_is_skipped_and_one_package_can_be_chosen(): void
    {
        $sub = $this->deliveredOrder();
        $oid = $sub->ecommerce_order_id;
        DB::table('ecommerce_sub_order_items')->where('id', $this->oddItem)->update(['ecommerce_product_variant_id' => null]);

        $r = $this->postJson("/api/v1/ecommerce/orders/{$oid}/buy-again", ['sub_order_id' => $sub->id], self::H)->assertOk()->json('data');
        $this->assertSame(['Odd (X)'], array_column($r['skipped'], 'name'));
        $this->assertSame('No longer sold.', $r['skipped'][0]['reason']);
        $this->assertSame(['Tee (M)'], array_column($r['added'], 'name'));

        $this->postJson("/api/v1/ecommerce/orders/{$oid}/buy-again", ['sub_order_id' => 99999], self::H)->assertNotFound();
    }

    public function test_choosing_one_package_leaves_the_others_out(): void
    {
        $sub = $this->deliveredOrder();
        $second = $sub->replicate();
        $second->sub_order_no = $sub->sub_order_no.'-B';
        $second->save();
        DB::table('ecommerce_sub_orders')->where('id', $second->id)->update(['ecommerce_order_id' => $sub->ecommerce_order_id]);
        foreach ($sub->items as $item) {
            $copy = $item->replicate();
            $copy->ecommerce_sub_order_id = $second->id;
            $copy->save();
        }

        $one = $this->postJson("/api/v1/ecommerce/orders/{$sub->ecommerce_order_id}/buy-again", ['sub_order_id' => $sub->id], self::H)->assertOk()->json('data');
        $this->assertSame(5, $one['cart_item_count'], 'only the chosen package: 2 + 3, not 10');

        DB::table('ecommerce_cart_items')->delete();
        $all = $this->postJson("/api/v1/ecommerce/orders/{$sub->ecommerce_order_id}/buy-again", [], self::H)->assertOk()->json('data');
        $this->assertSame(10, $all['cart_item_count'], 'without a choice, every package');
    }

    public function test_buy_again_needs_a_served_location_and_your_own_order(): void
    {
        $sub = $this->deliveredOrder();
        $oid = $sub->ecommerce_order_id;

        $this->postJson("/api/v1/ecommerce/orders/{$oid}/buy-again", [], ['X-Ecommerce-Lat' => '40.0', 'X-Ecommerce-Lng' => '10.0'])->assertStatus(422);
        $this->assertSame(0, DB::table('ecommerce_cart_items')->count());

        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        Sanctum::actingAs($other);
        $this->postJson("/api/v1/ecommerce/orders/{$oid}/buy-again", [], self::H)->assertNotFound();
    }

    // ------------------------------------------------------------------ invoice link

    private function stubSettingsTable(): void
    {
        Schema::create('third_party_settings', function ($t) {
            $t->increments('id');
            $t->string('module')->nullable();
            $t->string('name')->nullable();
            $t->text('value')->nullable();
            $t->timestamps();
        });
    }

    public function test_a_delivered_order_gets_a_short_lived_signed_link_to_its_invoice(): void
    {
        $this->stubSettingsTable();
        $sub = $this->deliveredOrder();
        $oid = $sub->ecommerce_order_id;

        $link = $this->getJson("/api/v1/ecommerce/orders/{$oid}/invoice-link")->assertOk()->json('data');
        $this->assertStringContainsString('signature=', $link['url']);
        $this->assertEqualsWithDelta(now()->addMinutes(15)->timestamp, strtotime($link['expires_at']), 5);

        // The link works without being signed in.
        $this->app['auth']->forgetGuards();
        $html = $this->get($link['url'])->assertOk()->getContent();
        $this->assertStringContainsString($sub->order->order_no, $html);
        $this->assertStringContainsString('Sold by One', $html);
        $this->assertStringContainsString('TAX INVOICE', $html);
    }

    public function test_a_link_that_is_not_signed_or_was_changed_or_ran_out_is_refused(): void
    {
        $this->stubSettingsTable();
        $sub = $this->deliveredOrder();
        $oid = $sub->ecommerce_order_id;
        $url = $this->getJson("/api/v1/ecommerce/orders/{$oid}/invoice-link")->json('data.url');

        $this->get("/ecommerce/invoice/{$oid}")->assertForbidden();
        $this->get(preg_replace('/signature=[0-9a-f]+/', 'signature=deadbeef', $url))->assertForbidden();
        $this->get(str_replace($oid, (string) \Illuminate\Support\Str::uuid(), $url))->assertForbidden();

        $this->travel(16)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_no_invoice_link_before_a_delivery_or_for_someone_elses_order(): void
    {
        $open = $this->place('cod', 1);
        Sanctum::actingAs($this->user);
        $this->getJson("/api/v1/ecommerce/orders/{$open->id}/invoice-link")->assertStatus(409)->assertJsonPath('error_code', 'not_delivered');

        $sub = $this->delivered();
        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/ecommerce/orders/{$sub->ecommerce_order_id}/invoice-link")->assertNotFound();
    }
}
