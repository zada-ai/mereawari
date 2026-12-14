<?php

namespace Tests\Feature\Home;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Services\GroceryHomeFeedService;
use Modules\Grocery\Services\StoreDiscoveryService;
use Tests\TestCase;

/**
 * The grocery shelves on the Home. Only groceries that can be bought right now show: approved, active, open
 * stores in range, in stock. A stand-in replaces the open-hours check (it needs timings and time zones).
 */
class GroceryHomeFeedTest extends TestCase
{
    private const HERE = ['lat' => 11.0, 'lng' => 77.0];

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
        Schema::create('service_locations', function ($t) {
            $t->increments('id');
            $t->string('timezone')->nullable();
        });
        Schema::create('grocery_stores', function ($t) {
            $t->increments('id');
            $t->string('name');
            $t->string('slug')->nullable();
            $t->string('logo')->nullable();
            $t->string('banner')->nullable();
            $t->decimal('rating', 3, 1)->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->decimal('delivery_radius_km', 6, 2)->nullable();
            $t->boolean('approve')->default(true);
            $t->boolean('active')->default(true);
            $t->boolean('is_open')->default(true);
            $t->unsignedInteger('preparation_time_mins')->default(10);
            $t->unsignedInteger('service_location_id')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('grocery_categories', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('grocery_store_id')->nullable();
            $t->string('name');
            $t->string('image')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('grocery_products', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('grocery_category_id')->nullable();
            $t->unsignedInteger('grocery_store_id');
            $t->string('sku')->nullable();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('image')->nullable();
            $t->string('unit_of_measure')->nullable();
            $t->decimal('unit_value', 10, 2)->default(1);
            $t->decimal('price', 10, 2)->default(0);
            $t->decimal('discount_price', 10, 2)->nullable();
            $t->integer('stock_qty')->default(10);
            $t->boolean('is_returnable')->default(true);
            $t->boolean('is_available')->default(true);
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('grocery_orders', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('user_id');
            $t->unsignedInteger('grocery_store_id');
            $t->string('status');
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('grocery_order_items', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('grocery_order_id');
            $t->unsignedInteger('grocery_product_id');
            $t->integer('quantity')->default(1);
            $t->decimal('base_price', 10, 2)->default(0);
            $t->decimal('price', 10, 2)->default(0);
            $t->decimal('discount', 10, 2)->default(0);
            $t->string('discount_type')->nullable();
            $t->string('status')->nullable();
            $t->timestamps();
        });

        // Open unless the store's name says Closed.
        $this->app->instance(StoreDiscoveryService::class, new class extends StoreDiscoveryService {
            public function __construct()
            {
            }

            public function isOpenNow(GroceryStore $store): bool
            {
                return ! str_contains((string) $store->name, 'Closed');
            }
        });
    }

    private function feed(): GroceryHomeFeedService
    {
        return app(GroceryHomeFeedService::class);
    }

    private function store(string $name = 'Store', array $over = []): int
    {
        return DB::table('grocery_stores')->insertGetId($over + ['name' => $name, 'slug' => strtolower($name), 'latitude' => 11.01, 'longitude' => 77.01, 'delivery_radius_km' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function product(int $store, string $name, array $over = []): int
    {
        return DB::table('grocery_products')->insertGetId($over + ['grocery_store_id' => $store, 'name' => $name, 'price' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Delivered (or other status) order of [productId => qty]. */
    private function order(int $user, int $store, array $items, string $status = 'delivered', ?\DateTimeInterface $when = null): int
    {
        $id = DB::table('grocery_orders')->insertGetId(['user_id' => $user, 'grocery_store_id' => $store, 'status' => $status, 'created_at' => $when ?? now(), 'updated_at' => $when ?? now()]);
        foreach ($items as $pid => $qty) {
            DB::table('grocery_order_items')->insert(['grocery_order_id' => $id, 'grocery_product_id' => $pid, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    // ------------------------------------------------------------------- deals

    public function test_deals_are_real_discounts_biggest_first_then_better_sellers(): void
    {
        $s1 = $this->store('One');
        $s2 = $this->store('Two');
        $s3 = $this->store('Three');
        $a = $this->product($s1, 'No discount');
        $b = $this->product($s1, '10 off', ['discount_price' => 90]);
        $c = $this->product($s2, '50 off', ['discount_price' => 50]);
        $d = $this->product($s3, '10 off but sells', ['discount_price' => 90]);
        $this->product($s3, 'Discount equal to price', ['discount_price' => 100]);
        $this->product($s3, 'Discount above price', ['discount_price' => 120]);
        $this->order(9, $s3, [$d => 7]);

        $this->assertSame(['50 off', '10 off but sells', '10 off'], $this->feed()->deals(self::HERE, 10)->pluck('name')->all());
        $this->assertSame(['50 off'], $this->feed()->deals(self::HERE, 1)->pluck('name')->all());
    }

    public function test_deals_never_show_what_cannot_be_bought_and_cap_each_store(): void
    {
        $good = $this->store('Good');
        $closed = $this->store('Closed Mart');
        $far = $this->store('Far', ['latitude' => 12.5, 'longitude' => 78.5]);
        foreach (['A', 'B', 'C'] as $n) {
            $this->product($good, "Good $n", ['discount_price' => 50]);
        }
        $this->product($good, 'Out of stock', ['discount_price' => 10, 'stock_qty' => 0]);
        $this->product($closed, 'Closed deal', ['discount_price' => 10]);
        $this->product($far, 'Far deal', ['discount_price' => 10]);

        $names = $this->feed()->deals(self::HERE, 10)->pluck('name')->all();

        $this->assertCount(2, $names, 'two per store');
        $this->assertSame([], array_values(array_intersect($names, ['Out of stock', 'Closed deal', 'Far deal'])));
    }

    public function test_deals_end_at_the_end_of_today(): void
    {
        $this->travelTo(now()->setTime(14, 30));

        $end = $this->feed()->dealsEndAt();

        $this->assertTrue($end->isSameDay(now()));
        $this->assertSame('23:59:59', $end->format('H:i:s'));
    }

    // ------------------------------------------------------------- fresh picks

    public function test_fresh_picks_are_recent_additions_newest_first(): void
    {
        $s1 = $this->store('One');
        $s2 = $this->store('Two');
        $s3 = $this->store('Three');
        $this->product($s1, 'Old', ['created_at' => now()->subDays(40)]);
        $this->product($s2, 'Last week', ['created_at' => now()->subDays(6)]);
        $this->product($s3, 'Yesterday', ['created_at' => now()->subDay()]);
        $this->product($s1, 'Edge in', ['created_at' => now()->subDays(13)]);
        $this->product($s2, 'Edge out', ['created_at' => now()->subDays(15)]);

        $this->assertSame(['Yesterday', 'Last week', 'Edge in'], $this->feed()->freshPicks(self::HERE, 10)->pluck('name')->all());
    }

    // --------------------------------------------------------- daily essentials

    public function test_essentials_are_only_what_has_actually_been_delivered_best_first(): void
    {
        $s1 = $this->store('One');
        $s2 = $this->store('Two');
        $milk = $this->product($s1, 'Milk');
        $bread = $this->product($s2, 'Bread');
        $this->product($s1, 'Never sold');
        $cancelled = $this->product($s2, 'Only cancelled');
        $this->order(9, $s1, [$milk => 30]);
        $this->order(9, $s2, [$bread => 12]);
        $this->order(9, $s2, [$cancelled => 99], 'cancelled_by_user');

        $this->assertSame(['Milk', 'Bread'], $this->feed()->dailyEssentials(self::HERE, 10)->pluck('name')->all());
    }

    // ---------------------------------------------------------------- buy again

    public function test_buy_again_lists_what_this_customer_bought_newest_first_one_row_each(): void
    {
        $s = $this->store();
        $milk = $this->product($s, 'Milk');
        $eggs = $this->product($s, 'Eggs');
        $rice = $this->product($s, 'Rice');
        $this->order(5, $s, [$milk => 1, $rice => 1], 'delivered', now()->subDays(20));
        $this->order(5, $s, [$milk => 2, $eggs => 1], 'delivered', now()->subDays(4));
        $this->order(6, $s, [$rice => 9], 'delivered', now()->subDay());
        $this->order(5, $s, [$rice => 9], 'placed', now()->subHour());

        $rows = $this->feed()->buyAgain(self::HERE, 5);

        $this->assertCount(3, $rows, 'one row per product, even when bought twice');
        $byName = $rows->mapWithKeys(fn ($r) => [$r['product']->name => $r['days_ago']])->sortKeys();
        $this->assertSame(['Eggs' => 4, 'Milk' => 4, 'Rice' => 20], $byName->all());
        $this->assertSame([4, 4, 20], $rows->pluck('days_ago')->all(), 'most recent purchase first');
        $this->assertSame('Rice', $rows->last()['product']->name);
    }

    public function test_buy_again_skips_what_cannot_be_bought_now_and_other_peoples_orders(): void
    {
        $good = $this->store('Good');
        $closed = $this->store('Closed Mart');
        $ok = $this->product($good, 'Available');
        $gone = $this->product($good, 'Out of stock', ['stock_qty' => 0]);
        $shut = $this->product($closed, 'Closed store item');
        $this->order(5, $good, [$ok => 1, $gone => 1]);
        $this->order(5, $closed, [$shut => 1]);
        $this->order(7, $good, [$this->product($good, 'Theirs') => 1]);

        $this->assertSame(['Available'], $this->feed()->buyAgain(self::HERE, 5)->map(fn ($r) => $r['product']->name)->all());
        $this->assertSame([], $this->feed()->buyAgain(self::HERE, 99)->all());
    }

    public function test_buy_again_is_not_capped_per_store_but_is_limited(): void
    {
        $s = $this->store();
        $ids = [];
        foreach (range(1, 5) as $i) {
            $ids[$this->product($s, "Item $i")] = 1;
        }
        $this->order(5, $s, $ids);

        $this->assertCount(5, $this->feed()->buyAgain(self::HERE, 5, 10), 'one store may supply every row');
        $this->assertCount(3, $this->feed()->buyAgain(self::HERE, 5, 3));
    }
}
