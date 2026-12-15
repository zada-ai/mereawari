<?php

namespace Tests\Feature\Home;

use App\Services\HomeOffersService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The Home deals strip: promo codes of every switched-on service in one list. Real promo / store tables (sqlite) are
 * used for food and courier; the checks are the switches, who may see a code, and the order.
 */
class HomeOffersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Schema::create('settings', function ($t) {
            $t->increments('id');
            $t->string('name')->unique();
            $t->string('category')->nullable();
            $t->text('value')->nullable();
            $t->string('field')->nullable();
            $t->text('option_value')->nullable();
            $t->string('group_name')->nullable();
            $t->timestamps();
        });
        Schema::create('food_stores', function ($t) {
            $t->increments('id');
            $t->string('name');
            $t->boolean('active')->default(1);
            $t->boolean('approve')->default(1);
            $t->softDeletes();
        });
        Schema::create('food_promo_codes', function ($t) {
            $t->increments('id');
            $t->string('code');
            $t->string('type')->default('percentage');
            $t->float('value');
            $t->float('min_order_value')->default(0);
            $t->float('max_discount_amount')->nullable();
            $t->integer('total_uses_limit')->nullable();
            $t->integer('per_user_limit')->default(1);
            $t->unsignedInteger('store_id')->nullable();
            $t->string('discount_target')->default('order');
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->boolean('active')->default(1);
        });
        Schema::create('food_promo_code_usages', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('promo_code_id');
            $t->unsignedInteger('user_id');
        });
        Schema::create('courier_promo_codes', function ($t) {
            $t->increments('id');
            $t->string('code');
            $t->string('type')->default('percent');
            $t->float('value');
            $t->float('min_fare')->default(0);
            $t->float('max_discount')->nullable();
            $t->integer('total_uses_limit')->nullable();
            $t->integer('per_user_limit')->nullable();
            $t->boolean('first_order_only')->default(0);
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->boolean('active')->default(1);
        });
        Schema::create('courier_promo_code_usages', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('promo_code_id');
            $t->unsignedInteger('user_id');
            $t->dateTime('released_at')->nullable();
        });
    }

    private function switchOn(string ...$keys): void
    {
        foreach ($keys as $k) {
            DB::table('settings')->updateOrInsert(['name' => $k], ['value' => '1']);
        }
        Cache::flush();
    }

    private function food(array $o = []): int
    {
        return DB::table('food_promo_codes')->insertGetId($o + ['code' => 'FOOD10', 'value' => 10]);
    }

    private function codes(?int $user = null): array
    {
        return array_column(app(HomeOffersService::class)->forCustomer($user), 'code');
    }

    public function test_a_switched_off_service_adds_nothing(): void
    {
        $this->food();
        $this->assertSame([], $this->codes());
        $this->switchOn('food-delivery-addon');
        $this->assertSame(['FOOD10'], $this->codes());
    }

    public function test_expired_inactive_and_not_yet_started_codes_are_left_out(): void
    {
        $this->switchOn('food-delivery-addon');
        $this->food(['code' => 'OLD', 'ends_at' => now()->subDay()]);
        $this->food(['code' => 'SOON', 'starts_at' => now()->addDay()]);
        $this->food(['code' => 'OFF', 'active' => 0]);
        $this->food(['code' => 'LIVE', 'ends_at' => now()->addDay()]);
        $this->assertSame(['LIVE'], $this->codes());
    }

    public function test_item_scoped_codes_and_codes_of_closed_stores_are_left_out(): void
    {
        $this->switchOn('food-delivery-addon');
        DB::table('food_stores')->insert(['id' => 1, 'name' => 'Open']);
        DB::table('food_stores')->insert(['id' => 2, 'name' => 'Closed', 'active' => 0]);
        $this->food(['code' => 'ITEMS', 'discount_target' => 'items']);
        $this->food(['code' => 'OPENSTORE', 'store_id' => 1]);
        $this->food(['code' => 'CLOSEDSTORE', 'store_id' => 2]);

        $offers = app(HomeOffersService::class)->forCustomer(null);

        $this->assertSame(['OPENSTORE'], array_column($offers, 'code'));
        $this->assertSame(['id' => 1, 'name' => 'Open'], $offers[0]['store']);
    }

    public function test_a_code_the_customer_has_used_up_is_hidden_from_them_only(): void
    {
        $this->switchOn('food-delivery-addon');
        $id = $this->food(['per_user_limit' => 1]);
        DB::table('food_promo_code_usages')->insert(['promo_code_id' => $id, 'user_id' => 7]);

        $this->assertSame([], $this->codes(7));
        $this->assertSame(['FOOD10'], $this->codes(8));
        $this->assertSame(['FOOD10'], $this->codes());
    }

    public function test_a_code_with_no_total_uses_left_is_hidden(): void
    {
        $this->switchOn('food-delivery-addon');
        $id = $this->food(['total_uses_limit' => 1]);
        DB::table('food_promo_code_usages')->insert(['promo_code_id' => $id, 'user_id' => 1]);
        $this->assertSame([], $this->codes());
    }

    public function test_courier_first_order_codes_hide_after_the_first_order(): void
    {
        $this->switchOn('courier-delivery-addon');
        $id = DB::table('courier_promo_codes')->insertGetId(['code' => 'FIRST', 'value' => 50, 'first_order_only' => 1]);
        DB::table('courier_promo_code_usages')->insert(['promo_code_id' => $id, 'user_id' => 3]);
        // A released (cancelled) use does not count.
        DB::table('courier_promo_code_usages')->insert(['promo_code_id' => $id, 'user_id' => 4, 'released_at' => now()]);

        $this->assertSame([], $this->codes(3));
        $this->assertSame(['FIRST'], $this->codes(4));
    }

    public function test_percent_deals_come_first_biggest_first_then_flat_ones(): void
    {
        $this->switchOn('food-delivery-addon', 'courier-delivery-addon');
        $this->food(['code' => 'FLAT100', 'type' => 'fixed', 'value' => 100]);
        $this->food(['code' => 'P20', 'value' => 20]);
        DB::table('courier_promo_codes')->insert(['code' => 'C30', 'value' => 30, 'max_discount' => 80, 'min_fare' => 200]);

        $offers = app(HomeOffersService::class)->forCustomer(null);

        $this->assertSame(['C30', 'P20', 'FLAT100'], array_column($offers, 'code'));
        $this->assertSame(['module' => 'courier', 'code' => 'C30', 'type' => 'percent', 'value' => 30.0, 'min_order' => 200.0, 'max_discount' => 80.0, 'ends_at' => null, 'store' => null], $offers[0]);
        $this->assertSame('flat', $offers[2]['type']);
    }

    public function test_the_endpoint_returns_the_list_and_limits_it(): void
    {
        $this->switchOn('food-delivery-addon');
        $this->food(['code' => 'A', 'value' => 10]);
        $this->food(['code' => 'B', 'value' => 20]);

        $r = $this->getJson('/api/v1/home/offers?limit=1');

        $r->assertOk()->assertJsonPath('success', true)->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'B');
        $this->getJson('/api/v1/home/offers?limit=99')->assertStatus(422);
    }
}
