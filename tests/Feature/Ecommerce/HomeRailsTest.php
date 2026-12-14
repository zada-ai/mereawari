<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceBanner;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceDiscoveryService;

/**
 * What the marketplace home adds for the redesign: trending, picked for you, brand offers, banner placement and the
 * stock / quick-add fields on every product row.
 */
class HomeRailsTest extends EcommerceTestCase
{
    private const A = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];

    private EcommerceDiscoveryService $discovery;

    private EcommerceStore $seller;

    private int $fashion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeZones();
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => '1']);
        Cache::flush();
        $this->discovery = app(EcommerceDiscoveryService::class);
        $this->seller = $this->makeSeller('Shop', self::ZONE_A);
        $this->fashion = $this->makeCategory('Fashion')->id;
    }

    private function product(string $name, ?int $categoryId = null, array $stocks = ['One' => 10], array $overrides = []): EcommerceProduct
    {
        return $this->liveProduct($this->seller, $categoryId ?? $this->fashion, $name, 100, $stocks, $overrides);
    }

    private function rate(EcommerceProduct $p, float $avg, int $count): void
    {
        $p->forceFill(['rating_avg' => $avg, 'rating_count' => $count])->save();
    }

    /** A sale of $qty units of $product in a sub-order with $status, placed $daysAgo days ago by $userId. */
    private function sell(EcommerceProduct $product, int $qty, string $status = 'delivered', int $daysAgo = 1, int $userId = 900): void
    {
        $at = now()->subDays($daysAgo);
        $orderId = (string) Str::uuid();
        DB::table('ecommerce_orders')->insert([
            'id' => $orderId, 'order_no' => 'EC-'.Str::random(8), 'user_id' => $userId, 'delivery_address' => 'Somewhere',
            'payment_method' => 'cod', 'created_at' => $at, 'updated_at' => $at,
        ]);
        $subId = DB::table('ecommerce_sub_orders')->insertGetId([
            'ecommerce_order_id' => $orderId, 'ecommerce_store_id' => $product->ecommerce_store_id, 'sub_order_no' => 'SO-'.Str::random(8),
            'status' => $status, 'created_at' => $at, 'updated_at' => $at,
        ]);
        DB::table('ecommerce_sub_order_items')->insert([
            'ecommerce_sub_order_id' => $subId, 'ecommerce_product_id' => $product->id, 'ecommerce_category_id' => $product->ecommerce_category_id,
            'product_name' => $product->name, 'sku' => 'SKU', 'unit_price' => 100, 'quantity' => $qty, 'line_total' => 100 * $qty,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /** @return list<string> */
    private function names(array $rows): array
    {
        return array_column($rows, 'name');
    }

    // ---------------------------------------------------------------- row fields

    public function test_rows_carry_available_qty_and_a_default_variant_only_for_single_variant_products(): void
    {
        $single = $this->product('Single', null, ['One' => 10]);
        $single->variants()->update(['reserved_qty' => 4]);
        $this->product('Multi', null, ['S' => 3, 'M' => 4]);
        $this->product('Gone', null, ['One' => 0]);

        $rows = collect($this->discovery->paginate(self::ZONE_A, [])->items())->keyBy('name');

        $this->assertSame(6, $rows['Single']['available_qty'], 'reserved units are not available');
        $this->assertSame($single->variants()->first()->id, $rows['Single']['default_variant_id']);
        $this->assertSame(7, $rows['Multi']['available_qty']);
        $this->assertNull($rows['Multi']['default_variant_id'], 'a product with several variants needs the picker');
        $this->assertSame(0, $rows['Gone']['available_qty']);
        $this->assertNull($rows['Gone']['default_variant_id'], 'sold out cannot be quick-added');
    }

    // ---------------------------------------------------------------- trending

    public function test_trending_ranks_by_units_sold_in_the_last_30_days_and_ignores_non_sales(): void
    {
        $low = $this->product('Low');
        $high = $this->product('High');
        $mid = $this->product('Mid');
        $cancelled = $this->product('Cancelled');
        $old = $this->product('Old');
        $this->sell($low, 1);
        $this->sell($high, 5);
        $this->sell($high, 2, 'placed');
        $this->sell($mid, 4);
        $this->sell($cancelled, 50, 'cancelled');
        $this->sell($cancelled, 50, 'pending_payment');
        $this->sell($old, 50, 'delivered', 45);

        $trending = $this->discovery->home(self::ZONE_A)['trending'];

        $this->assertSame(['High', 'Mid', 'Low'], array_slice($this->names($trending), 0, 3));
        $this->assertContains('Cancelled', $this->names($trending), 'it can still appear through the backfill, just not by those sales');
        $ranked = array_slice($this->names($trending), 0, 3);
        $this->assertNotContains('Cancelled', $ranked);
        $this->assertNotContains('Old', $ranked);
    }

    public function test_trending_backfills_with_best_rated_when_there_are_few_sales(): void
    {
        $sold = $this->product('Sold');
        $this->sell($sold, 1);
        $great = $this->product('Great');
        $this->rate($great, 4.8, 50);
        $meh = $this->product('Meh');
        $this->rate($meh, 3.0, 2);
        $this->product('Unrated');

        $trending = $this->names($this->discovery->home(self::ZONE_A)['trending']);

        $this->assertSame(['Sold', 'Great', 'Meh', 'Unrated'], $trending);
    }

    public function test_trending_is_capped_and_only_has_the_zones_products(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->product("P$i");
        }
        $this->liveProduct($this->makeSeller('Far', self::ZONE_B), $this->fashion, 'Far Tee');

        $trending = $this->discovery->home(self::ZONE_A)['trending'];

        $this->assertCount(8, $trending);
        $this->assertNotContains('Far Tee', $this->names($trending));
        $this->assertSame([], $this->discovery->home(null)['trending']);
    }

    public function test_a_product_that_stops_being_visible_drops_out_of_a_cached_ranking(): void
    {
        $a = $this->product('A');
        $this->product('B');
        $this->assertCount(2, $this->discovery->home(self::ZONE_A)['trending']);

        $a->variants()->update(['is_active' => false]);   // still cached as an id, no longer visible

        $this->assertSame(['B'], $this->names($this->discovery->home(self::ZONE_A)['trending']));
    }

    // ---------------------------------------------------------------- picked for you

    public function test_picked_for_you_follows_the_categories_the_customer_bought_from(): void
    {
        $shoes = $this->makeCategory('Shoes')->id;
        $bought = $this->product('Bought Sneaker', $shoes);
        $this->product('Other Sneaker', $shoes);
        $this->product('Loafer', $shoes);
        $this->product('A Shirt', $this->fashion);
        $this->sell($bought, 1, 'delivered', 3, 777);

        $home = $this->discovery->home(self::ZONE_A, 777);

        $this->assertTrue($home['picked_personalised']);
        $this->assertEqualsCanonicalizing(['Other Sneaker', 'Loafer'], $this->names($home['picked_for_you']));
    }

    public function test_picked_for_you_also_uses_the_cart(): void
    {
        $shoes = $this->makeCategory('Shoes')->id;
        $carted = $this->product('Carted Sneaker', $shoes);
        $this->product('Other Sneaker', $shoes);
        $this->product('Loafer', $shoes);
        $cartId = DB::table('ecommerce_carts')->insertGetId(['user_id' => 888, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ecommerce_cart_items')->insert([
            'ecommerce_cart_id' => $cartId, 'ecommerce_product_variant_id' => $carted->variants()->first()->id,
            'ecommerce_store_id' => $this->seller->id, 'quantity' => 1, 'unit_price_snapshot' => 100, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $home = $this->discovery->home(self::ZONE_A, 888);

        $this->assertTrue($home['picked_personalised']);
        $this->assertEqualsCanonicalizing(['Other Sneaker', 'Loafer'], $this->names($home['picked_for_you']));
    }

    public function test_guests_and_customers_without_history_get_top_rated_that_trending_is_not_showing(): void
    {
        // Ten sold products fill Trending; the two well-rated unsold ones are what is left to pick.
        for ($i = 1; $i <= 8; $i++) {
            $this->sell($this->product("Item$i"), 10 - $i + 1);
        }
        $this->rate($this->product('Fan Favourite'), 4.9, 30);
        $this->rate($this->product('Solid'), 4.2, 10);
        $this->rate($this->product('Poorly Rated'), 2.5, 40);

        foreach ([null, 12345] as $user) {
            $home = $this->discovery->home(self::ZONE_A, $user);
            $this->assertFalse($home['picked_personalised']);
            $this->assertSame(['Fan Favourite', 'Solid'], $this->names($home['picked_for_you']));
        }
    }

    public function test_one_matching_product_is_not_enough_to_call_it_personalised(): void
    {
        $shoes = $this->makeCategory('Shoes')->id;
        $bought = $this->product('Bought Sneaker', $shoes);
        $this->product('Only Other', $shoes);
        $this->sell($bought, 1, 'delivered', 3, 777);

        $home = $this->discovery->home(self::ZONE_A, 777);

        $this->assertFalse($home['picked_personalised']);
    }

    public function test_the_home_endpoint_personalises_for_a_signed_in_customer_only(): void
    {
        $shoes = $this->makeCategory('Shoes')->id;
        $bought = $this->product('Bought Sneaker', $shoes);
        $this->product('Other Sneaker', $shoes);
        $this->product('Loafer', $shoes);
        $user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara']));
        $this->sell($bought, 1, 'delivered', 3, $user->id);

        $this->assertFalse($this->getJson('/api/v1/ecommerce/home', self::A)->assertOk()->json('data.picked_personalised'));

        Sanctum::actingAs($user);
        $signedIn = $this->getJson('/api/v1/ecommerce/home', self::A)->assertOk()->json('data');
        $this->assertTrue($signedIn['picked_personalised']);
        $this->assertEqualsCanonicalizing(['Other Sneaker', 'Loafer'], $this->names($signedIn['picked_for_you']));
    }

    // ---------------------------------------------------------------- brands

    public function test_home_brands_carry_best_discount_root_categories_and_main_category(): void
    {
        $shoes = $this->makeCategory('Shoes', ['parent_id' => $this->fashion])->id;
        $home = $this->makeCategory('Home')->id;
        $acme = $this->makeBrand('Acme');
        $plain = $this->makeBrand('Plain');
        $a = $this->product('Acme Sneaker', $shoes, ['One' => 5], ['brand_id' => $acme->id]);
        $a->variants()->update(['price' => 60, 'compare_at_price' => 100]);          // 40% off
        $b = $this->product('Acme Lamp', $home, ['One' => 5], ['brand_id' => $acme->id]);
        $b->variants()->update(['price' => 90, 'compare_at_price' => 100]);          // 10% off
        $c = $this->product('Acme Shoe 2', $shoes, ['One' => 5], ['brand_id' => $acme->id]);
        $this->product('Plain Mug', $home, ['One' => 5], ['brand_id' => $plain->id]);

        $brands = collect($this->discovery->home(self::ZONE_A)['brands'])->keyBy('name');

        $this->assertSame(40, $brands['Acme']['max_discount_percent']);
        $this->assertEqualsCanonicalizing([$this->fashion, $home], $brands['Acme']['category_ids'], 'a sub-category rolls up to its root');
        $this->assertSame('Fashion', $brands['Acme']['category'], 'two of its three products sit under Fashion');
        $this->assertSame(0, $brands['Plain']['max_discount_percent']);
        $this->assertSame([$home], $brands['Plain']['category_ids']);
        $this->assertSame('Home', $brands['Plain']['category']);
        $this->assertArrayNotHasKey('max_discount_percent', $this->discovery->filters(self::ZONE_A)['brands'][0], 'the filter facets stay lean');
    }

    // ---------------------------------------------------------------- banners

    public function test_banners_report_their_placement_and_existing_ones_are_hero(): void
    {
        EcommerceBanner::query()->create(['title' => 'Old', 'link_type' => 'none', 'sort_order' => 1]);
        EcommerceBanner::query()->create(['title' => 'Strip', 'link_type' => 'none', 'sort_order' => 2, 'placement' => 'promo']);
        DB::table('ecommerce_banners')->insert(['title' => 'Legacy', 'link_type' => 'none', 'sort_order' => 3, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $banners = collect($this->getJson('/api/v1/ecommerce/home', self::A)->assertOk()->json('data.banners'))->pluck('placement', 'title');

        $this->assertSame(['Old' => 'hero', 'Strip' => 'promo', 'Legacy' => 'hero'], $banners->all());
    }

    // ---------------------------------------------------------------- on sale / discount sort

    public function test_on_sale_filters_to_discounted_products_and_discount_sort_puts_the_deepest_first(): void
    {
        $small = $this->product('Small Deal');
        $small->variants()->update(['price' => 90, 'compare_at_price' => 100]);
        $big = $this->product('Big Deal');
        $big->variants()->update(['price' => 40, 'compare_at_price' => 100]);
        $this->product('Full Price');

        $this->assertEqualsCanonicalizing(['Small Deal', 'Big Deal'], $this->names($this->discovery->paginate(self::ZONE_A, ['on_sale' => '1'])->items()));
        $this->assertSame(['Big Deal', 'Small Deal', 'Full Price'], $this->names($this->discovery->paginate(self::ZONE_A, ['sort' => 'discount'])->items()));
        $this->assertSame(['Big Deal', 'Small Deal'], $this->names($this->discovery->paginate(self::ZONE_A, ['on_sale' => 'true', 'sort' => 'discount'])->items()));
    }

    public function test_the_products_endpoint_accepts_on_sale_and_the_discount_sort(): void
    {
        $this->product('Deal')->variants()->update(['price' => 50, 'compare_at_price' => 100]);
        $this->product('Full Price');

        $json = $this->getJson('/api/v1/ecommerce/products?on_sale=1&sort=discount', self::A)->assertOk()->json('data');

        $this->assertSame(['Deal'], $this->names($json));
        $this->getJson('/api/v1/ecommerce/products?sort=nonsense', self::A)->assertStatus(422);
    }
}
