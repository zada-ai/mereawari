<?php

namespace Tests\Feature\Home;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Services\FoodHomeFeedService;
use Modules\FoodDelivery\Services\StoreDiscoveryService;
use Tests\TestCase;

/**
 * The dish shelves on the food Home. Only dishes that can be ordered right now show: available, from an approved,
 * active, open restaurant in range. A stand-in replaces the open-hours check (it needs timings and time zones).
 */
class FoodHomeFeedTest extends TestCase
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
        Schema::create('food_stores', function ($t) {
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
            $t->unsignedInteger('preparation_time_mins')->default(30);
            $t->unsignedInteger('service_location_id')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('food_store_timings', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('food_store_id');
            $t->unsignedInteger('day_of_week');
        });
        Schema::create('food_menu_categories', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('food_store_id')->nullable();
            $t->string('name');
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('food_menu_items', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('food_menu_category_id')->nullable();
            $t->unsignedInteger('food_store_id');
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('image')->nullable();
            $t->decimal('base_price', 10, 2)->default(100);
            $t->decimal('discount', 10, 2)->nullable();
            $t->string('discount_type')->nullable();
            $t->string('food_type')->nullable();
            $t->boolean('is_available')->default(true);
            $t->unsignedInteger('preparation_time_mins')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->boolean('has_variants')->default(false);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('food_orders', function ($t) {
            $t->string('id')->primary();
            $t->unsignedInteger('user_id');
            $t->unsignedInteger('food_store_id');
            $t->string('status');
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('food_order_items', function ($t) {
            $t->increments('id');
            $t->string('food_order_id');
            $t->unsignedInteger('food_menu_item_id');
            $t->integer('quantity')->default(1);
            $t->timestamps();
        });

        // Open unless the restaurant's name says Closed.
        $this->app->instance(StoreDiscoveryService::class, new class extends StoreDiscoveryService {
            public function __construct()
            {
            }

            public function isOpenNow(FoodStore $store): bool
            {
                return ! str_contains((string) $store->name, 'Closed');
            }
        });
    }

    private function feed(): FoodHomeFeedService
    {
        return app(FoodHomeFeedService::class);
    }

    private function store(string $name = 'Store', array $over = []): int
    {
        return DB::table('food_stores')->insertGetId($over + ['name' => $name, 'slug' => strtolower($name), 'latitude' => 11.01, 'longitude' => 77.01, 'delivery_radius_km' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function dish(int $store, string $name, array $over = []): int
    {
        return DB::table('food_menu_items')->insertGetId($over + ['food_store_id' => $store, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function category(int $store, string $name): int
    {
        return DB::table('food_menu_categories')->insertGetId(['food_store_id' => $store, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function order(int $user, int $store, array $items, string $status = 'delivered', ?\DateTimeInterface $when = null, ?string $id = null): string
    {
        $id ??= 'o'.DB::table('food_orders')->count();
        DB::table('food_orders')->insert(['id' => $id, 'user_id' => $user, 'food_store_id' => $store, 'status' => $status, 'created_at' => $when ?? now(), 'updated_at' => $when ?? now()]);
        foreach ($items as $dish => $qty) {
            DB::table('food_order_items')->insert(['food_order_id' => $id, 'food_menu_item_id' => $dish, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    // ------------------------------------------------------------ quick bites

    public function test_quick_bites_are_ready_within_twenty_minutes_quickest_first(): void
    {
        $s = $this->store('One', ['preparation_time_mins' => 45]);
        $fast = $this->store('Fast', ['preparation_time_mins' => 12]);
        $s2 = $this->store('Two', ['preparation_time_mins' => 45]);
        $s3 = $this->store('Three', ['preparation_time_mins' => 45]);
        $s4 = $this->store('Four', ['preparation_time_mins' => 45]);
        $this->dish($s2, 'Slow by restaurant');                                  // falls back to 45 min
        $this->dish($s, 'Ten', ['preparation_time_mins' => 10]);
        $this->dish($s3, 'Twenty', ['preparation_time_mins' => 20]);
        $this->dish($s4, 'Twenty one', ['preparation_time_mins' => 21]);
        $this->dish($fast, 'Inherits twelve');

        $names = $this->feed()->quickBites(self::HERE, 10)->pluck('name')->all();

        $this->assertSame(['Ten', 'Inherits twelve', 'Twenty'], $names);
    }

    // ------------------------------------------------------------------ deals

    public function test_deals_need_a_real_discount_biggest_share_first_percent_and_fixed(): void
    {
        $s1 = $this->store('One');
        $s2 = $this->store('Two');
        $s3 = $this->store('Three');
        $this->dish($s1, 'No discount');
        $this->dish($s1, 'Ten percent', ['discount' => 10, 'discount_type' => 'percentage']);
        $this->dish($s2, 'Fifty fixed', ['discount' => 50, 'discount_type' => 'fixed']);                 // 50%
        $this->dish($s3, 'Thirty percent', ['discount' => 30, 'discount_type' => 'percentage']);
        $this->dish($s3, 'Zero discount', ['discount' => 0, 'discount_type' => 'percentage']);
        $this->dish($s3, 'Type none', ['discount' => 20, 'discount_type' => null]);

        $deals = $this->feed()->deals(self::HERE, 10);

        $this->assertSame(['Fifty fixed', 'Thirty percent', 'Ten percent'], $deals->pluck('name')->all());
        $p = $this->feed()->present($deals[0]);
        $this->assertEquals(['price' => 50.0, 'save' => 50.0, 'discount_pct' => 50, 'base_price' => 100.0], array_intersect_key($p, array_flip(['price', 'save', 'discount_pct', 'base_price'])));
        $this->assertSame(['id' => $s2, 'name' => 'Two', 'logo_url' => null], $p['store']);
    }

    public function test_ties_go_to_the_better_seller(): void
    {
        $s = $this->store('One');
        $this->dish($s, 'Quiet', ['discount' => 20, 'discount_type' => 'percentage']);
        $busy = $this->dish($s, 'Busy', ['discount' => 20, 'discount_type' => 'percentage']);
        $this->order(9, $s, [$busy => 5]);
        $this->order(9, $s, [$busy => 50], 'cancelled_by_user');          // cancelled sales do not count

        $this->assertSame(['Busy', 'Quiet'], $this->feed()->deals(self::HERE, 10)->pluck('name')->all());
    }

    // --------------------------------------------------- what can be ordered

    public function test_dishes_that_cannot_be_ordered_never_show_and_each_restaurant_is_capped(): void
    {
        $good = $this->store('Good');
        $closed = $this->store('Closed Cafe');
        $off = $this->store('Switched Off', ['is_open' => false]);
        $unapproved = $this->store('Unapproved', ['approve' => false]);
        $far = $this->store('Far', ['latitude' => 12.5, 'longitude' => 78.5]);
        $d = ['discount' => 30, 'discount_type' => 'percentage'];
        foreach (['A', 'B', 'C'] as $n) {
            $this->dish($good, "Good $n", $d);
        }
        // Bigger discounts than the good ones, so they would lead the shelf if they were allowed through.
        $big = ['discount' => 90, 'discount_type' => 'percentage'];
        $this->dish($good, 'Unavailable', $big + ['is_available' => false]);
        $this->dish($good, 'Inactive', $big + ['active' => false]);
        $this->dish($closed, 'Closed deal', $d);
        $this->dish($off, 'Off deal', $d);
        $this->dish($unapproved, 'Unapproved deal', $d);
        $this->dish($far, 'Far deal', $d);

        $names = $this->feed()->deals(self::HERE, 10)->pluck('name')->all();

        $this->assertCount(2, $names, 'two per restaurant');
        foreach ($names as $n) {
            $this->assertStringStartsWith('Good', $n);
        }
    }

    // ----------------------------------------------------------- sweet tooth

    public function test_sweet_tooth_is_dishes_of_dessert_like_categories_best_sellers_first(): void
    {
        $s = $this->store('One');
        $dessert = $this->category($s, 'Desserts');
        $cakes = $this->category($s, 'Cakes & Bakery');
        $mains = $this->category($s, 'Main Course');
        $pongal = $this->category($s, 'Sweet Pongal & Breakfast');
        $this->dish($s, 'Ven pongal', ['food_menu_category_id' => $pongal]);
        $this->dish($s, 'Biryani', ['food_menu_category_id' => $mains]);
        $this->dish($s, 'Quiet pudding', ['food_menu_category_id' => $dessert]);
        $cake = $this->dish($s, 'Chocolate cake', ['food_menu_category_id' => $cakes]);
        $this->dish($s, 'No category');
        $this->order(9, $s, [$cake => 3]);

        // A category merely containing the word "sweet" is not a dessert category.
        $this->assertSame(['Chocolate cake', 'Quiet pudding'], $this->feed()->sweetTooth(self::HERE, 10)->pluck('name')->all());
    }

    public function test_sweet_tooth_is_empty_when_nobody_has_desserts(): void
    {
        $s = $this->store('One');
        $this->dish($s, 'Biryani', ['food_menu_category_id' => $this->category($s, 'Mains')]);

        $this->assertCount(0, $this->feed()->sweetTooth(self::HERE));
    }

    // ----------------------------------------------------------- order again

    public function test_order_again_lists_restaurants_most_recent_first_with_days_and_dishes(): void
    {
        $a = $this->store('Alpha');
        $b = $this->store('Beta');
        $biryani = $this->dish($a, 'Biryani');
        $naan = $this->dish($a, 'Naan');
        $pizza = $this->dish($b, 'Pizza');
        $this->order(1, $a, [$biryani => 1, $naan => 2], 'delivered', now()->subDays(10));
        $this->order(1, $b, [$pizza => 1], 'rated', now()->subDays(3));
        $this->order(1, $a, [$naan => 1], 'delivered', now()->subDays(40));   // older order of Alpha: its latest stays the 10 day one

        $rows = $this->feed()->orderAgain(self::HERE, 1);

        $this->assertSame(['Beta', 'Alpha'], $rows->map(fn ($r) => $r['store']->name)->all());
        $this->assertSame([3, 10], $rows->pluck('days_ago')->all());
        $this->assertSame(['Biryani', 'Naan'], $rows[1]['items']);
    }

    public function test_order_again_is_this_customers_only_delivered_orders_at_restaurants_that_can_deliver_now(): void
    {
        $open = $this->store('Open');
        $closed = $this->store('Closed Cafe');
        $far = $this->store('Far', ['latitude' => 12.5, 'longitude' => 78.5]);
        $x = $this->dish($open, 'X');
        $this->order(1, $open, [$x => 1], 'delivered', now()->subDays(2));
        $this->order(1, $closed, [$this->dish($closed, 'Y') => 1], 'delivered');
        $this->order(1, $far, [$this->dish($far, 'Z') => 1], 'delivered');
        $this->order(1, $open, [$x => 1], 'cancelled_by_user');       // newer, but not delivered: the 2 days stay
        $this->order(2, $this->store('Someone Elses'), [$this->dish($open, 'W') => 1], 'delivered');

        $rows = $this->feed()->orderAgain(self::HERE, 1);
        $this->assertSame(['Open'], $rows->map(fn ($r) => $r['store']->name)->all());
        $this->assertSame([2], $rows->pluck('days_ago')->all());
        $this->assertCount(0, $this->feed()->orderAgain(self::HERE, 3), 'a customer with no delivered orders has none');
    }
}
