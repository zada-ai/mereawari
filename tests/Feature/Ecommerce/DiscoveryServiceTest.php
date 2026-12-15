<?php

namespace Tests\Feature\Ecommerce;

use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceDiscoveryService;

class DiscoveryServiceTest extends EcommerceTestCase
{
    private EcommerceDiscoveryService $discovery;

    protected function setUp(): void
    {
        parent::setUp();
        $this->discovery = app(EcommerceDiscoveryService::class);
    }

    private function names(?string $zone, array $params = []): array
    {
        return collect($this->discovery->paginate($zone, $params)->items())->pluck('name')->all();
    }

    // ---------------------------------------------------------------- visibility

    public function test_only_sellers_serving_the_customers_zone_are_visible(): void
    {
        $cat = $this->makeCategory();
        $this->liveProduct($this->makeSeller('Local', self::ZONE_A), $cat->id, 'Local Tee');
        $this->liveProduct($this->makeSeller('Far', self::ZONE_B), $cat->id, 'Far Tee');
        $this->liveProduct($this->makeSeller('Nowhere'), $cat->id, 'Unzoned Tee');

        $this->assertSame(['Local Tee'], $this->names(self::ZONE_A));
        $this->assertSame(['Far Tee'], $this->names(self::ZONE_B));
        $this->assertSame([], $this->names(null), 'unknown or unserved location sees nothing');
    }

    public function test_unapproved_inactive_and_closed_sellers_are_hidden(): void
    {
        $cat = $this->makeCategory();
        $this->liveProduct($this->makeSeller('Ok', self::ZONE_A), $cat->id, 'Visible');
        $this->liveProduct($this->makeSeller('Pending', self::ZONE_A, ['approve' => false]), $cat->id, 'Pending Item');
        $this->liveProduct($this->makeSeller('Off', self::ZONE_A, ['active' => false]), $cat->id, 'Inactive Item');
        $this->liveProduct($this->makeSeller('Closed', self::ZONE_A, ['is_open' => false]), $cat->id, 'Closed Item');

        $this->assertSame(['Visible'], $this->names(self::ZONE_A));
    }

    public function test_draft_hidden_and_variantless_products_are_hidden(): void
    {
        $cat = $this->makeCategory();
        $seller = $this->makeSeller('S', self::ZONE_A);
        $this->liveProduct($seller, $cat->id, 'Live');
        $this->liveProduct($seller, $cat->id, 'Draft', 100, ['One' => 1], ['status' => 'draft']);
        $this->liveProduct($seller, $cat->id, 'Pulled', 100, ['One' => 1], ['status' => 'hidden']);
        $noActive = $this->liveProduct($seller, $cat->id, 'All Off');
        $noActive->variants()->update(['is_active' => false]);

        $this->assertSame(['Live'], $this->names(self::ZONE_A));
    }

    public function test_inactive_categories_hide_their_whole_subtree(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $parent = $this->makeCategory('Fashion');
        $child = $this->makeCategory('Shoes', ['parent_id' => $parent->id]);
        $other = $this->makeCategory('Home');
        $this->liveProduct($seller, $child->id, 'Sneaker');
        $this->liveProduct($seller, $other->id, 'Mug');

        $this->assertEqualsCanonicalizing(['Sneaker', 'Mug'], $this->names(self::ZONE_A));

        $parent->update(['active' => false]);
        $this->discovery = app(EcommerceDiscoveryService::class); // the category tree is cached per instance
        $this->assertSame(['Mug'], $this->names(self::ZONE_A), 'a child of an inactive parent disappears too');
    }

    public function test_products_of_inactive_brands_are_hidden_but_brandless_ones_stay(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $cat = $this->makeCategory();
        $brand = $this->makeBrand('Acme');
        $this->liveProduct($seller, $cat->id, 'Branded', 100, ['One' => 1], ['brand_id' => $brand->id]);
        $this->liveProduct($seller, $cat->id, 'Plain');

        $brand->update(['active' => false]);
        $this->assertSame(['Plain'], $this->names(self::ZONE_A));
    }

    // ---------------------------------------------------------------- search

    public function test_search_matches_name_brand_category_and_sku_and_requires_every_word(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $men = $this->makeCategory('Menswear');
        $brand = $this->makeBrand('Northwind');
        $this->liveProduct($seller, $men->id, 'Cotton Tee', 100, ['One' => 1], ['brand_id' => $brand->id]);
        $this->liveProduct($seller, $men->id, 'Wool Scarf');

        $this->assertSame(['Cotton Tee'], $this->names(self::ZONE_A, ['q' => 'cotton']));
        $this->assertSame(['Cotton Tee'], $this->names(self::ZONE_A, ['q' => 'northwind']), 'brand');
        $this->assertEqualsCanonicalizing(['Cotton Tee', 'Wool Scarf'], $this->names(self::ZONE_A, ['q' => 'menswear']), 'category');
        $this->assertSame(['Wool Scarf'], $this->names(self::ZONE_A, ['q' => 'WOOLSC']), 'sku prefix');
        $this->assertSame(['Cotton Tee'], $this->names(self::ZONE_A, ['q' => 'cotton menswear']), 'all words must match');
        $this->assertSame([], $this->names(self::ZONE_A, ['q' => 'cotton scarf']));
    }

    public function test_like_wildcards_in_the_query_are_literal(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $cat = $this->makeCategory();
        $this->liveProduct($seller, $cat->id, '100% Cotton');
        $this->liveProduct($seller, $cat->id, 'Plain Tee');

        $this->assertSame(['100% Cotton'], $this->names(self::ZONE_A, ['q' => '100%']));
        $this->assertSame(['100% Cotton'], $this->names(self::ZONE_A, ['q' => '%']), 'a lone % is a literal, not a wildcard');
    }

    public function test_relevance_puts_exact_and_prefix_name_matches_first(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $cat = $this->makeCategory();
        $this->liveProduct($seller, $cat->id, 'Big Tee Shirt');
        $this->liveProduct($seller, $cat->id, 'Tee');
        $this->liveProduct($seller, $cat->id, 'Tee Shirt');

        $this->assertSame(['Tee', 'Tee Shirt', 'Big Tee Shirt'], $this->names(self::ZONE_A, ['q' => 'tee']));
    }

    // ---------------------------------------------------------------- filters & sorting

    public function test_category_filter_includes_sub_categories(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $fashion = $this->makeCategory('Fashion');
        $shoes = $this->makeCategory('Shoes', ['parent_id' => $fashion->id]);
        $home = $this->makeCategory('Home');
        $this->liveProduct($seller, $shoes->id, 'Sneaker');
        $this->liveProduct($seller, $fashion->id, 'Hat');
        $this->liveProduct($seller, $home->id, 'Mug');

        $this->assertEqualsCanonicalizing(['Sneaker', 'Hat'], $this->names(self::ZONE_A, ['category_id' => $fashion->id]));
        $this->assertSame(['Sneaker'], $this->names(self::ZONE_A, ['category_id' => $shoes->id]));
    }

    public function test_brand_seller_price_and_stock_filters(): void
    {
        $a = $this->makeSeller('A', self::ZONE_A);
        $b = $this->makeSeller('B', self::ZONE_A);
        $cat = $this->makeCategory();
        $brand = $this->makeBrand('Acme');
        $this->liveProduct($a, $cat->id, 'Cheap', 50, ['One' => 5], ['brand_id' => $brand->id]);
        $this->liveProduct($b, $cat->id, 'Pricey', 500, ['One' => 5]);
        $this->liveProduct($b, $cat->id, 'Sold Out', 80, ['One' => 0]);

        $this->assertSame(['Cheap'], $this->names(self::ZONE_A, ['brand_id' => $brand->id]));
        $this->assertEqualsCanonicalizing(['Pricey', 'Sold Out'], $this->names(self::ZONE_A, ['store_id' => $b->id]));
        $this->assertSame(['Pricey'], $this->names(self::ZONE_A, ['min_price' => 100]));
        $this->assertEqualsCanonicalizing(['Cheap', 'Sold Out'], $this->names(self::ZONE_A, ['max_price' => 100]));
        $this->assertEqualsCanonicalizing(['Cheap', 'Pricey'], $this->names(self::ZONE_A, ['in_stock' => 'true']));
    }

    public function test_price_filter_uses_any_matching_variant_and_stock_filter_counts_held_units(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $cat = $this->makeCategory();
        $service = app(\Modules\Ecommerce\Services\EcommerceProductService::class);
        $payload = $this->productPayload($cat->id, ['name' => 'Mixed']);
        $payload['options'] = [['name' => 'Size', 'values' => ['S', 'L']]];
        $payload['variants'] = [
            ['sku' => 'MIX-S', 'price' => 20, 'stock_qty' => 3, 'options' => ['S']],
            ['sku' => 'MIX-L', 'price' => 200, 'stock_qty' => 3, 'options' => ['L']],
        ];
        $service->save($seller, $service->validate($payload, $seller));

        $this->assertSame(['Mixed'], $this->names(self::ZONE_A, ['min_price' => 150]), 'the L variant qualifies');
        $this->assertSame(['Mixed'], $this->names(self::ZONE_A, ['max_price' => 30]));
        $this->assertSame([], $this->names(self::ZONE_A, ['min_price' => 30, 'max_price' => 150]), 'no single variant in range');

        EcommerceProductVariant::query()->update(['reserved_qty' => 3]); // everything held by open orders
        $this->assertSame([], $this->names(self::ZONE_A, ['in_stock' => '1']));
    }

    public function test_sorting_and_pagination(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $cat = $this->makeCategory();
        foreach ([300 => 'C', 100 => 'A', 200 => 'B'] as $price => $name) {
            $this->liveProduct($seller, $cat->id, $name, $price);
        }

        $this->assertSame(['A', 'B', 'C'], $this->names(self::ZONE_A, ['sort' => 'price_asc']));
        $this->assertSame(['C', 'B', 'A'], $this->names(self::ZONE_A, ['sort' => 'price_desc']));
        $this->assertSame(['B', 'A', 'C'], $this->names(self::ZONE_A, ['sort' => 'newest']), 'newest = last created first (B was created last)');

        $page = $this->discovery->paginate(self::ZONE_A, ['sort' => 'price_asc', 'per_page' => 2, 'page' => 2]);
        $this->assertSame(3, $page->total());
        $this->assertSame(['C'], collect($page->items())->pluck('name')->all());
    }

    public function test_listing_rows_carry_price_range_discount_and_stock_flag(): void
    {
        $seller = $this->makeSeller('Shop', self::ZONE_A);
        $cat = $this->makeCategory('Fashion');
        $service = app(\Modules\Ecommerce\Services\EcommerceProductService::class);
        $payload = $this->productPayload($cat->id, ['name' => 'Tee']);
        $payload['options'] = [['name' => 'Size', 'values' => ['S', 'M']]];
        $payload['variants'] = [
            ['sku' => 'T-S', 'price' => 80, 'compare_at_price' => 100, 'stock_qty' => 2, 'options' => ['S']],
            ['sku' => 'T-M', 'price' => 120, 'stock_qty' => 0, 'options' => ['M']],
        ];
        $service->save($seller, $service->validate($payload, $seller));

        $row = $this->discovery->paginate(self::ZONE_A, [])->items()[0];
        $this->assertSame(80.0, $row['price_min']);
        $this->assertSame(120.0, $row['price_max']);
        $this->assertSame(20, $row['discount_percent']);
        $this->assertSame(100.0, $row['compare_at_price']);
        $this->assertTrue($row['in_stock']);
        $this->assertSame(2, $row['variant_count']);
        $this->assertSame('Shop', $row['seller']['name']);
        $this->assertSame('Fashion', $row['category']);
    }

    // ---------------------------------------------------------------- product page

    public function test_product_page_shows_live_availability_and_hides_inactive_variants(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $cat = $this->makeCategory('Shoes', ['return_window_days' => 10]);
        $product = $this->liveProduct($seller, $cat->id, 'Sneaker', 99, ['8' => 5, '9' => 0, '10' => 2]);
        $product->variants()->where('sku', 'like', '%-10')->update(['is_active' => false]);
        $product->variants()->where('sku', 'like', '%-8')->update(['reserved_qty' => 2]);

        $page = $this->discovery->product($product->id, self::ZONE_A);

        $this->assertSame(['8', '9'], array_column($page['variants'], 'label'));
        $this->assertSame(3, $page['variants'][0]['available_qty'], '5 on hand minus 2 held');
        $this->assertTrue($page['variants'][0]['in_stock']);
        $this->assertFalse($page['variants'][1]['in_stock']);
        $this->assertSame(['Size'], array_column($page['options'], 'name'));
        $this->assertSame(['Shoes'], $page['category']['path']);
        $this->assertSame(['returnable' => true, 'window_days' => 10], $page['return_policy']);
        $this->assertSame('S', $page['seller']['name']);
    }

    public function test_product_page_reports_non_returnable_products(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $cat = $this->makeCategory('Innerwear', ['is_returnable' => false]);
        $product = $this->liveProduct($seller, $cat->id, 'Socks');

        $page = $this->discovery->product($product->id, self::ZONE_A);
        $this->assertSame(['returnable' => false, 'window_days' => 0], $page['return_policy']);
    }

    public function test_product_page_is_null_outside_the_zone_or_when_hidden(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $cat = $this->makeCategory();
        $product = $this->liveProduct($seller, $cat->id, 'Tee');

        $this->assertNotNull($this->discovery->product($product->id, self::ZONE_A));
        $this->assertNull($this->discovery->product($product->id, self::ZONE_B));
        $this->assertNull($this->discovery->product($product->id, null));

        $product->update(['status' => EcommerceProduct::STATUS_HIDDEN]);
        $this->assertNull($this->discovery->product($product->id, self::ZONE_A));
    }

    // ---------------------------------------------------------------- home, facets, suggestions

    public function test_home_lists_categories_with_rolled_up_counts_and_only_where_products_exist(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $fashion = $this->makeCategory('Fashion');
        $shoes = $this->makeCategory('Shoes', ['parent_id' => $fashion->id]);
        $this->makeCategory('Empty');
        $this->liveProduct($seller, $shoes->id, 'Sneaker');
        $this->liveProduct($seller, $fashion->id, 'Hat');

        $home = $this->discovery->home(self::ZONE_A);

        $this->assertSame(['Fashion'], array_column($home['categories'], 'name'), 'Empty has nothing; Shoes is not top level');
        $this->assertSame(2, $home['categories'][0]['product_count'], 'parent counts its children');
        $this->assertEqualsCanonicalizing(['Sneaker', 'Hat'], array_column($home['new_arrivals'], 'name'));
        $this->assertSame([], $home['deals']);
    }

    public function test_deals_are_products_with_a_compare_at_price_above_price_best_first(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $cat = $this->makeCategory();
        $service = app(\Modules\Ecommerce\Services\EcommerceProductService::class);
        foreach ([['Small Deal', 90, 100], ['Big Deal', 50, 100], ['No Deal', 100, null]] as [$name, $price, $compare]) {
            $payload = $this->simplePayload($cat->id, strtoupper(substr($name, 0, 3)).'-1', ['name' => $name]);
            $payload['variants'][0]['price'] = $price;
            $payload['variants'][0]['compare_at_price'] = $compare;
            $service->save($seller, $service->validate($payload, $seller));
        }

        $deals = $this->discovery->home(self::ZONE_A)['deals'];
        $this->assertSame(['Big Deal', 'Small Deal'], array_column($deals, 'name'));
        $this->assertSame([50, 10], array_column($deals, 'discount_percent'));
    }

    public function test_home_is_empty_without_a_zone(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $this->liveProduct($seller, $this->makeCategory()->id, 'Tee');

        $home = $this->discovery->home(null);
        $this->assertSame([], $home['categories']);
        $this->assertSame([], $home['new_arrivals']);
        $this->assertSame([], $home['brands']);
    }

    public function test_filters_facets_count_only_visible_products_and_give_a_price_range(): void
    {
        $a = $this->makeSeller('A', self::ZONE_A);
        $far = $this->makeSeller('Far', self::ZONE_B);
        $cat = $this->makeCategory('Fashion');
        $acme = $this->makeBrand('Acme');
        $other = $this->makeBrand('Other');
        $this->liveProduct($a, $cat->id, 'One', 40, ['One' => 1], ['brand_id' => $acme->id]);
        $this->liveProduct($a, $cat->id, 'Two', 400, ['One' => 1], ['brand_id' => $acme->id]);
        $this->liveProduct($far, $cat->id, 'Elsewhere', 9999, ['One' => 1], ['brand_id' => $other->id]);

        $f = $this->discovery->filters(self::ZONE_A);

        $this->assertSame(2, $f['categories'][0]['product_count']);
        $this->assertSame(['Acme'], array_column($f['brands'], 'name'), 'a brand only sold in another zone is not a facet');
        $this->assertSame(2, $f['brands'][0]['product_count']);
        $this->assertSame(40.0, $f['price_min']);
        $this->assertSame(400.0, $f['price_max']);
    }

    public function test_suggestions_cover_products_brands_and_categories(): void
    {
        $seller = $this->makeSeller('S', self::ZONE_A);
        $cat = $this->makeCategory('Teapots');
        $brand = $this->makeBrand('Teako');
        $this->liveProduct($seller, $cat->id, 'Tea Cup', 10, ['One' => 1], ['brand_id' => $brand->id]);
        $this->liveProduct($seller, $cat->id, 'Wool Hat');

        $s = $this->discovery->suggest('tea', self::ZONE_A);

        $this->assertSame(['Tea Cup'], array_column($s['products'], 'name'));
        $this->assertSame(['Teako'], array_column($s['brands'], 'name'));
        $this->assertSame(['Teapots'], array_column($s['categories'], 'name'));
        $this->assertSame(['products' => [], 'brands' => [], 'categories' => []], $this->discovery->suggest('t', self::ZONE_A), 'one letter is too short');
        $this->assertSame([], $this->discovery->suggest('tea', self::ZONE_B)['products']);
    }
}
