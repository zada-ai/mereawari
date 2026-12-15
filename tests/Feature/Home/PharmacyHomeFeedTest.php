<?php

namespace Tests\Feature\Home;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Services\PharmacyHomeFeedService;
use Modules\Pharmacy\Services\StoreDiscoveryService;
use Tests\TestCase;

/**
 * The medicine shelves on the pharmacy Home. Only medicines that can be bought right now show: approved, active, open
 * stores in range, in stock. A stand-in replaces the open-hours check (it needs timings and time zones).
 */
class PharmacyHomeFeedTest extends TestCase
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
        Schema::create('pharmacy_stores', function ($t) {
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
        Schema::create('pharmacy_categories', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('pharmacy_store_id')->nullable();
            $t->string('name');
            $t->string('image')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('pharmacy_products', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('pharmacy_category_id')->nullable();
            $t->unsignedInteger('pharmacy_store_id');
            $t->string('sku')->nullable();
            $t->string('name');
            $t->string('generic_name')->nullable();
            $t->string('manufacturer')->nullable();
            $t->string('strength')->nullable();
            $t->string('dosage_form')->nullable();
            $t->string('pack_size')->nullable();
            $t->text('description')->nullable();
            $t->string('image')->nullable();
            $t->string('unit_of_measure')->nullable();
            $t->decimal('unit_value', 10, 2)->default(1);
            $t->decimal('price', 10, 2)->default(0);
            $t->decimal('discount_price', 10, 2)->nullable();
            $t->integer('stock_qty')->default(10);
            $t->boolean('requires_prescription')->default(false);
            $t->boolean('is_returnable')->default(true);
            $t->boolean('is_available')->default(true);
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('pharmacy_orders', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('user_id');
            $t->unsignedInteger('pharmacy_store_id');
            $t->string('status');
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('pharmacy_order_items', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('pharmacy_order_id');
            $t->unsignedInteger('pharmacy_product_id');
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

            public function isOpenNow(PharmacyStore $store): bool
            {
                return ! str_contains((string) $store->name, 'Closed');
            }
        });
    }

    private function feed(): PharmacyHomeFeedService
    {
        return app(PharmacyHomeFeedService::class);
    }

    private function store(string $name = 'Store', array $over = []): int
    {
        return DB::table('pharmacy_stores')->insertGetId($over + ['name' => $name, 'slug' => strtolower($name), 'latitude' => 11.01, 'longitude' => 77.01, 'delivery_radius_km' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function category(string $name, ?int $store = null, array $over = []): int
    {
        return DB::table('pharmacy_categories')->insertGetId($over + ['name' => $name, 'pharmacy_store_id' => $store, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function product(int $store, string $name, array $over = []): int
    {
        return DB::table('pharmacy_products')->insertGetId($over + ['pharmacy_store_id' => $store, 'name' => $name, 'price' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Delivered (or other status) order of [productId => qty]. */
    private function order(int $user, int $store, array $items, string $status = 'delivered', ?\DateTimeInterface $when = null): int
    {
        $id = DB::table('pharmacy_orders')->insertGetId(['user_id' => $user, 'pharmacy_store_id' => $store, 'status' => $status, 'created_at' => $when ?? now(), 'updated_at' => $when ?? now()]);
        foreach ($items as $pid => $qty) {
            DB::table('pharmacy_order_items')->insert(['pharmacy_order_id' => $id, 'pharmacy_product_id' => $pid, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    // ------------------------------------------------------------------ popular

    public function test_best_sellers_first_then_the_bigger_discount(): void
    {
        $s = $this->store();
        $a = $this->product($s, 'A sells 5');
        $b = $this->product($s, 'B sells 20');
        $c = $this->product($s, 'C no sales 50% off', ['price' => 100, 'discount_price' => 50]);
        $d = $this->product($s, 'D no sales 10% off', ['price' => 100, 'discount_price' => 90]);
        $s2 = $this->store('Two');
        $this->order(1, $s, [$a => 5, $b => 20]);

        $names = $this->feed()->popular(self::HERE, 10)->pluck('name')->all();

        // The per-store cap is two, so a second store is needed to see the rest of the order.
        $this->assertSame(['B sells 20', 'A sells 5'], array_slice($names, 0, 2));
        $this->assertSame(['B sells 20', 'A sells 5'], $names, 'only two per store');
        $e = $this->product($s2, 'Z 50% off', ['discount_price' => 50]);
        $f = $this->product($s2, 'F 10% off', ['discount_price' => 90]);
        $this->assertSame(['B sells 20', 'A sells 5', 'Z 50% off', 'F 10% off'], $this->feed()->popular(self::HERE, 10)->pluck('name')->all());
        $this->assertSame(['B sells 20'], $this->feed()->popular(self::HERE, 1)->pluck('name')->all(), 'the limit applies');
    }

    public function test_only_units_that_were_received_count_as_sold(): void
    {
        $s = $this->store();
        $a = $this->product($s, 'A');
        $b = $this->product($s, 'B');
        $this->order(1, $s, [$a => 50], 'cancelled_by_user');
        $this->order(1, $s, [$a => 50], 'placed');
        $this->order(1, $s, [$b => 1], 'rated');

        $this->assertSame(['B', 'A'], $this->feed()->popular(self::HERE, 5)->pluck('name')->all());
    }

    public function test_nothing_unbuyable_is_ever_shown(): void
    {
        $good = $this->store('Good');
        $closed = $this->store('Closed Chemist');
        $unapproved = $this->store('Unapproved', ['approve' => false]);
        $inactive = $this->store('Inactive', ['active' => false]);
        $shut = $this->store('Shut', ['is_open' => false]);
        $far = $this->store('Far', ['latitude' => 12.5, 'longitude' => 78.5]);
        $deleted = $this->store('Deleted', ['deleted_at' => now()]);
        $nowhere = $this->store('Nowhere', ['latitude' => null, 'longitude' => null]);
        $this->product($good, 'Visible');
        $this->product($good, 'Out of stock', ['stock_qty' => 0]);
        $this->product($good, 'Switched off', ['is_available' => false]);
        $this->product($good, 'Inactive product', ['active' => false]);
        $this->product($good, 'Deleted product', ['deleted_at' => now()]);
        foreach ([$closed, $unapproved, $inactive, $shut, $far, $deleted, $nowhere] as $bad) {
            $this->product($bad, 'From a bad store '.$bad);
        }

        $this->assertSame(['Visible'], $this->feed()->popular(self::HERE, 10)->pluck('name')->all());
    }

    public function test_a_store_may_use_its_own_radius(): void
    {
        $tight = $this->store('Tight', ['delivery_radius_km' => 0.5, 'latitude' => 11.05, 'longitude' => 77.0]);   // about 5.5 km away
        $wide = $this->store('Wide', ['delivery_radius_km' => 20, 'latitude' => 11.1, 'longitude' => 77.0]);       // about 11 km away
        $this->product($tight, 'Tight product');
        $this->product($wide, 'Wide product');

        $this->assertSame(['Wide product'], $this->feed()->popular(self::HERE, 10)->pluck('name')->all());
    }

    // ------------------------------------------------------------- recommended

    public function test_recommended_follows_the_categories_the_customer_buys_without_repeating_popular(): void
    {
        $s1 = $this->store('One');
        $s2 = $this->store('Two');
        $s3 = $this->store('Three');
        $vit = $this->category('Vitamins');
        $skin = $this->category('Skin');
        // Popular shelf (limit 2): the two best sellers.
        $hot1 = $this->product($s1, 'Hot 1', ['pharmacy_category_id' => $skin]);
        $hot2 = $this->product($s2, 'Hot 2', ['pharmacy_category_id' => $skin]);
        $bought = $this->product($s3, 'Bought vitamin', ['pharmacy_category_id' => $vit]);
        $this->product($s3, 'Other vitamin', ['pharmacy_category_id' => $vit]);
        $this->product($s2, 'A skin cream', ['pharmacy_category_id' => $skin]);
        $this->order(9, $s1, [$hot1 => 30, $hot2 => 25]);
        $this->order(5, $s3, [$bought => 1], 'delivered', now()->subDays(60));

        $names = $this->feed()->recommended(self::HERE, 5, 2)->pluck('name')->all();

        $this->assertSame(['Bought vitamin', 'Other vitamin'], $names, 'vitamins, like the customer buys, and not the popular ones');
    }

    public function test_a_best_seller_in_the_customers_own_category_is_not_shown_twice(): void
    {
        $s1 = $this->store('One');
        $s2 = $this->store('Two');
        $vit = $this->category('Vitamins');
        $top = $this->product($s1, 'Top vitamin', ['pharmacy_category_id' => $vit]);
        $this->product($s2, 'Second vitamin', ['pharmacy_category_id' => $vit]);
        $old = $this->product($s2, 'Old purchase', ['pharmacy_category_id' => $vit, 'stock_qty' => 0]);
        $this->order(9, $s1, [$top => 40]);
        $this->order(5, $s2, [$old => 1], 'delivered', now()->subDays(80));

        $this->assertSame(['Top vitamin'], $this->feed()->popular(self::HERE, 1)->pluck('name')->all());
        $this->assertSame(['Second vitamin'], $this->feed()->recommended(self::HERE, 5, 1)->pluck('name')->all());
    }

    public function test_something_bought_in_the_last_thirty_days_is_not_recommended_again(): void
    {
        $s = $this->store();
        $s2 = $this->store('Two');
        $cat = $this->category('Vitamins');
        $hot = $this->product($s2, 'Hot seller', ['pharmacy_category_id' => $this->category('Pain')]);
        $recent = $this->product($s, 'Bought yesterday', ['pharmacy_category_id' => $cat]);
        $this->product($s2, 'Another vitamin', ['pharmacy_category_id' => $cat]);
        $this->order(9, $s2, [$hot => 50]);
        $this->order(5, $s, [$recent => 1], 'delivered', now()->subDay());

        $this->assertSame(['Another vitamin'], $this->feed()->recommended(self::HERE, 5, 1)->pluck('name')->all());
    }

    public function test_signed_out_or_new_customers_get_the_next_best_sellers_after_popular(): void
    {
        $stores = [$this->store('A'), $this->store('B'), $this->store('C')];
        $ids = [];
        foreach ($stores as $i => $s) {
            $ids[] = $this->product($s, 'Product '.($i + 1));
            $this->order(9, $s, [$ids[$i] => 30 - $i * 10]);
        }

        $popular = $this->feed()->popular(self::HERE, 2)->pluck('name')->all();
        $rest = $this->feed()->recommended(self::HERE, null, 2)->pluck('name')->all();

        $this->assertSame(['Product 1', 'Product 2'], $popular);
        $this->assertSame(['Product 3'], $rest);
        $this->assertSame(['Product 3'], $this->feed()->recommended(self::HERE, 12345, 2)->pluck('name')->all(), 'a customer with no history is treated the same');
    }

    // ----------------------------------------------------------------- reorder

    public function test_the_last_delivered_order_is_offered_again_with_what_is_still_available(): void
    {
        $s = $this->store('Apollo');
        $a = $this->product($s, 'Metformin 500mg', ['requires_prescription' => true]);
        $b = $this->product($s, 'Telmisartan 40mg');
        $gone = $this->product($s, 'Discontinued', ['stock_qty' => 0]);
        $this->order(5, $s, [$a => 2], 'delivered', now()->subDays(90));
        $this->order(5, $s, [$a => 2, $b => 1, $gone => 3], 'delivered', now()->subDays(27));
        $this->order(5, $s, [$b => 1], 'placed', now()->subDay());

        $r = $this->feed()->reorder(self::HERE, 5);

        $this->assertSame(27, $r['ordered_days_ago']);
        $this->assertSame('Apollo', $r['store']['name']);
        $this->assertSame([['product_id' => $a, 'name' => 'Metformin 500mg', 'quantity' => 2, 'requires_prescription' => true], ['product_id' => $b, 'name' => 'Telmisartan 40mg', 'quantity' => 1, 'requires_prescription' => false]], $r['items']);
        $this->assertSame(1, $r['unavailable_count']);
        $this->assertTrue($r['requires_prescription']);
    }

    public function test_reorder_is_for_that_customer_only_and_only_after_a_delivery(): void
    {
        $s = $this->store();
        $a = $this->product($s, 'A');
        $this->order(1, $s, [$a => 1], 'delivered');
        $this->order(2, $s, [$a => 1], 'cancelled_by_store');

        $this->assertNotNull($this->feed()->reorder(self::HERE, 1));
        $this->assertNull($this->feed()->reorder(self::HERE, 2));
        $this->assertNull($this->feed()->reorder(self::HERE, 3));
    }

    public function test_reorder_needs_the_store_to_serve_this_location_now(): void
    {
        $closed = $this->store('Closed Chemist');
        $far = $this->store('Far', ['latitude' => 12.5, 'longitude' => 78.5]);
        $shut = $this->store('Shut', ['is_open' => false]);
        foreach ([1 => $closed, 2 => $far, 3 => $shut] as $user => $store) {
            $this->order($user, $store, [$this->product($store, 'Item '.$user) => 1]);
            $this->assertNull($this->feed()->reorder(self::HERE, $user), "store $store should not be offered");
        }
    }

    public function test_reorder_is_nothing_when_no_item_can_be_bought_any_more(): void
    {
        $s = $this->store();
        $a = $this->product($s, 'A', ['stock_qty' => 0]);
        $this->order(1, $s, [$a => 1]);

        $this->assertNull($this->feed()->reorder(self::HERE, 1));
    }

    // ------------------------------------------------------------ health needs

    public function test_categories_are_counted_by_name_across_stores_most_stocked_first(): void
    {
        $s1 = $this->store('One');
        $s2 = $this->store('Two');
        $fever1 = $this->category('Fever & Cough', $s1);
        $fever2 = $this->category('fever & cough', $s2);
        $skin = $this->category('Skin Care', $s1);
        $hidden = $this->category('Switched off', $s1, ['active' => false]);
        $gone = $this->category('Deleted', $s1, ['deleted_at' => now()]);
        $this->product($s1, 'F1', ['pharmacy_category_id' => $fever1]);
        $this->product($s1, 'F2', ['pharmacy_category_id' => $fever1]);
        $this->product($s2, 'F3', ['pharmacy_category_id' => $fever2]);
        $this->product($s1, 'S1', ['pharmacy_category_id' => $skin]);
        $this->product($s1, 'S2 out of stock', ['pharmacy_category_id' => $skin, 'stock_qty' => 0]);
        $this->product($s1, 'H', ['pharmacy_category_id' => $hidden]);
        $this->product($s1, 'G', ['pharmacy_category_id' => $gone]);

        $needs = $this->feed()->healthNeeds(self::HERE, 8);

        $this->assertSame([['name' => 'Fever & Cough', 'count' => 3], ['name' => 'Skin Care', 'count' => 1]], $needs);
        $this->assertCount(1, $this->feed()->healthNeeds(self::HERE, 1));
    }
}
