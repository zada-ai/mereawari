<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceProduct;

/**
 * The customer-facing HTTP contract: browse is public but needs a location, the cart needs a
 * signed-in customer. When ECOMMERCE_DUMP_FIXTURES=<dir> is set the real JSON is written there for
 * the customer app's contract tests.
 */
class CustomerApiTest extends EcommerceTestCase
{
    private const A = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];   // zone A

    private const B = ['X-Ecommerce-Lat' => '28.61', 'X-Ecommerce-Lng' => '77.20'];   // zone B

    private const NOWHERE = ['X-Ecommerce-Lat' => '55.0', 'X-Ecommerce-Lng' => '10.0']; // no zone

    private EcommerceProduct $tee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeZones();
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => '1']);

        $seller = $this->makeSeller('Northwind Outlet', self::ZONE_A);
        $fashion = $this->makeCategory('Fashion');
        $brand = $this->makeBrand('Northwind');
        $service = app(\Modules\Ecommerce\Services\EcommerceProductService::class);
        $payload = $this->productPayload($fashion->id, ['name' => 'Classic Tee', 'brand_id' => $brand->id, 'description' => 'Soft cotton']);
        $payload['variants'][0]['compare_at_price'] = 699;
        $this->tee = $service->save($seller, $service->validate($payload, $seller));
        $this->liveProduct($this->makeSeller('Far Away', self::ZONE_B), $fashion->id, 'Far Tee');
    }

    private function dump(string $name, array $json): void
    {
        $dir = getenv('ECOMMERCE_DUMP_FIXTURES');
        if ($dir) {
            @mkdir($dir, 0777, true);
            unset($json['debug']);   // stack traces carry local paths and have no place in a fixture
            file_put_contents(rtrim($dir, '/')."/customer_{$name}.json", json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
    }

    private function customer(): User
    {
        return User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara']));
    }

    // ---------------------------------------------------------------- location

    public function test_saving_a_location_reports_whether_it_is_serviceable(): void
    {
        $ok = $this->postJson('/api/v1/ecommerce/location', ['lat' => 12.97, 'lng' => 77.59, 'address' => 'MG Road'])->assertCreated()->json();
        $this->assertTrue($ok['data']['serviceable']);
        $this->assertSame(self::ZONE_A, $ok['data']['zone_id']);

        $no = $this->postJson('/api/v1/ecommerce/location', ['lat' => 55, 'lng' => 10])->assertCreated()->json();
        $this->assertFalse($no['data']['serviceable']);
        $this->assertNull($no['data']['zone_id']);

        $this->postJson('/api/v1/ecommerce/location', ['lat' => 200, 'lng' => 0])->assertStatus(422);
    }

    public function test_reading_a_location_when_none_was_sent_is_404(): void
    {
        $this->getJson('/api/v1/ecommerce/location')->assertNotFound();
        $this->getJson('/api/v1/ecommerce/location', self::A)->assertOk()->assertJsonPath('data.serviceable', true);
    }

    // ---------------------------------------------------------------- browse

    public function test_browsing_without_a_location_is_empty_and_says_so(): void
    {
        $json = $this->getJson('/api/v1/ecommerce/products')->assertOk()->json();
        $this->assertSame([], $json['data']);
        $this->assertTrue($json['meta']['location_required']);
        $this->assertFalse($json['meta']['serviceable']);
    }

    public function test_browsing_outside_every_zone_is_empty_and_not_serviceable(): void
    {
        $json = $this->getJson('/api/v1/ecommerce/products', self::NOWHERE)->assertOk()->json();
        $this->assertSame([], $json['data']);
        $this->assertFalse($json['meta']['location_required']);
        $this->assertFalse($json['meta']['serviceable']);
    }

    public function test_each_zone_sees_only_its_own_sellers(): void
    {
        $a = $this->getJson('/api/v1/ecommerce/products', self::A)->assertOk()->json();
        $b = $this->getJson('/api/v1/ecommerce/products', self::B)->assertOk()->json();

        $this->dump('products_list', $a);
        $this->assertSame(['Classic Tee'], array_column($a['data'], 'name'));
        $this->assertSame(['Far Tee'], array_column($b['data'], 'name'));
        $this->assertTrue($a['meta']['serviceable']);
        $this->assertSame(['current_page', 'last_page', 'per_page', 'total', 'has_more', 'serviceable', 'location_required'], array_keys($a['meta']));
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'image_url', 'brand', 'category', 'seller', 'price_min', 'price_max', 'compare_at_price', 'discount_percent', 'variant_count', 'in_stock', 'rating', 'rating_count', 'available_qty', 'default_variant_id'],
            array_keys($a['data'][0])
        );
    }

    public function test_search_sort_and_filter_parameters_are_validated_and_applied(): void
    {
        $this->getJson('/api/v1/ecommerce/products?sort=cheapest', self::A)->assertStatus(422);
        $this->getJson('/api/v1/ecommerce/products?per_page=500', self::A)->assertStatus(422);
        $this->getJson('/api/v1/ecommerce/products?min_price=-1', self::A)->assertStatus(422);

        $this->assertSame(['Classic Tee'], array_column($this->getJson('/api/v1/ecommerce/products?q=cotton', self::A)->json('data'), 'name'));
        $this->assertSame([], $this->getJson('/api/v1/ecommerce/products?q=nothing-matches', self::A)->json('data'));
        $this->assertSame([], $this->getJson('/api/v1/ecommerce/products?max_price=10', self::A)->json('data'));
    }

    public function test_product_page_and_its_404s(): void
    {
        $json = $this->getJson("/api/v1/ecommerce/products/{$this->tee->id}", self::A)->assertOk()->json();
        $this->dump('product_detail', $json);

        $this->assertSame('Classic Tee', $json['data']['name']);
        $this->assertSame(['Size', 'Colour'], array_column($json['data']['options'], 'name'));
        $this->assertCount(4, $json['data']['variants']);
        $this->assertSame(['id', 'sku', 'price', 'compare_at_price', 'options', 'label', 'available_qty', 'in_stock'], array_keys($json['data']['variants'][0]));
        $this->assertEquals(699, $json['data']['variants'][0]['compare_at_price']);
        $this->assertSame('Northwind Outlet', $json['data']['seller']['name']);

        $this->getJson("/api/v1/ecommerce/products/{$this->tee->id}", self::B)->assertNotFound();
        $this->getJson("/api/v1/ecommerce/products/{$this->tee->id}")->assertNotFound();
        $this->getJson('/api/v1/ecommerce/products/999999', self::A)->assertNotFound();
    }

    public function test_seller_page_is_zone_gated_and_lists_only_its_own_products(): void
    {
        $seller = $this->tee->store;

        $json = $this->getJson("/api/v1/ecommerce/sellers/{$seller->id}", self::A)->assertOk()->json();
        $this->dump('seller', $json);
        $this->assertSame('Northwind Outlet', $json['data']['name']);
        $this->assertTrue($json['data']['is_open']);
        $this->assertSame(1, $json['data']['product_count']);
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'logo_url', 'banner_url', 'city', 'is_open', 'rating', 'rating_count', 'handling_fee', 'free_shipping_threshold', 'packing_time_mins', 'product_count', 'offer', 'return_policy'],
            array_keys($json['data'])
        );
        $this->assertSame(7, $json['data']['return_policy']['default_window_days']);

        $list = $this->getJson("/api/v1/ecommerce/products?store_id={$seller->id}", self::A)->assertOk()->json();
        $this->assertSame(['Classic Tee'], array_column($list['data'], 'name'));
        $this->assertSame([], $this->getJson("/api/v1/ecommerce/products?store_id={$seller->id}", self::B)->json('data'));

        $this->dump('seller_not_found', $this->getJson("/api/v1/ecommerce/sellers/{$seller->id}", self::B)->assertNotFound()->json());
        $this->getJson("/api/v1/ecommerce/sellers/{$seller->id}")->assertNotFound();
        $this->getJson("/api/v1/ecommerce/sellers/{$seller->id}", self::NOWHERE)->assertNotFound();
        $this->getJson('/api/v1/ecommerce/sellers/999999', self::A)->assertNotFound();
    }

    public function test_a_seller_that_is_not_approved_or_inactive_has_no_page(): void
    {
        $seller = $this->tee->store;

        $seller->update(['approve' => false]);
        $this->getJson("/api/v1/ecommerce/sellers/{$seller->id}", self::A)->assertNotFound();

        $seller->update(['approve' => true, 'active' => false]);
        $this->getJson("/api/v1/ecommerce/sellers/{$seller->id}", self::A)->assertNotFound();
    }

    public function test_a_closed_seller_keeps_its_page_but_lists_no_products(): void
    {
        $seller = $this->tee->store;
        $seller->update(['is_open' => false]);

        $json = $this->getJson("/api/v1/ecommerce/sellers/{$seller->id}", self::A)->assertOk()->json();
        $this->assertFalse($json['data']['is_open']);
        $this->assertSame(0, $json['data']['product_count']);
        $this->assertSame([], $this->getJson("/api/v1/ecommerce/products?store_id={$seller->id}", self::A)->json('data'));
    }

    public function test_home_filters_and_suggestions(): void
    {
        $home = $this->getJson('/api/v1/ecommerce/home', self::A)->assertOk()->json();
        $this->dump('home', $home);
        $this->assertSame(['banners', 'categories', 'brands', 'new_arrivals', 'deals', 'trending', 'picked_for_you', 'picked_personalised'], array_keys($home['data']));
        $this->assertSame(['Fashion'], array_column($home['data']['categories'], 'name'));
        $this->assertSame(['Classic Tee'], array_column($home['data']['deals'], 'name'));

        $filters = $this->getJson('/api/v1/ecommerce/filters', self::A)->assertOk()->json();
        $this->dump('filters', $filters);
        $this->assertSame(['categories', 'brands', 'price_min', 'price_max', 'sorts'], array_keys($filters['data']));

        $suggest = $this->getJson('/api/v1/ecommerce/products/suggest?q=clas', self::A)->assertOk()->json();
        $this->assertSame(['Classic Tee'], array_column($suggest['data']['products'], 'name'));
        $this->getJson('/api/v1/ecommerce/products/suggest', self::A)->assertStatus(422);
    }

    // ---------------------------------------------------------------- cart

    public function test_product_delivery_and_related_payloads(): void
    {
        $this->fakeShipping();
        $this->tee->store->update(['latitude' => 12.9, 'longitude' => 77.5, 'preparation_time_mins' => 20, 'free_shipping_threshold' => 1000]);
        $this->liveProduct($this->tee->store, $this->tee->ecommerce_category_id, 'Plain Tee');

        $delivery = $this->getJson("/api/v1/ecommerce/products/{$this->tee->id}/delivery", self::A)->assertOk()->json();
        $this->dump('product_delivery', $delivery);
        $this->assertSame(
            ['serviceable', 'shipping_cost', 'shipping_fee', 'free_shipping_applied', 'free_shipping_threshold', 'shipping_error', 'distance_km', 'dispatch_in_mins', 'eta_mins', 'cod'],
            array_keys($delivery['data'])
        );
        $this->assertSame(['available', 'reason'], array_keys($delivery['data']['cod']));

        $related = $this->getJson("/api/v1/ecommerce/products/{$this->tee->id}/related", self::A)->assertOk()->json();
        $this->dump('product_related', $related);
        $this->assertSame(['Plain Tee'], array_column($related['data'], 'name'));
    }

    public function test_the_cart_requires_a_signed_in_customer(): void
    {
        $this->getJson('/api/v1/ecommerce/cart', self::A)->assertUnauthorized();
        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => 1], self::A)->assertUnauthorized();
    }

    public function test_adding_needs_a_serviceable_location(): void
    {
        Sanctum::actingAs($this->customer());
        $variant = $this->tee->variants->first()->id;

        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variant])->assertStatus(422)->assertJsonValidationErrors('location');
        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variant], self::NOWHERE)->assertStatus(422)->assertJsonValidationErrors('location');
        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variant], self::B)->assertStatus(422)->assertJsonValidationErrors('variant_id');
    }

    public function test_the_full_cart_flow_over_http(): void
    {
        Sanctum::actingAs($this->customer());
        $variants = $this->tee->variants;

        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variants[0]->id, 'quantity' => 2], self::A)->assertCreated();
        $added = $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variants[1]->id], self::A)->assertCreated()->json();
        $this->dump('cart', $added);

        $this->assertSame(3, $added['data']['item_count']);
        $this->assertSame(2, $added['data']['line_count']);
        $this->assertTrue($added['data']['checkout_ready']);
        $this->assertSame(['id', 'variant_id', 'product_id', 'name', 'label', 'sku', 'image_url', 'quantity', 'unit_price', 'compare_at_price', 'discount_percent', 'price_snapshot', 'price_changed', 'line_total', 'available_qty', 'status'], array_keys($added['data']['groups'][0]['items'][0]));

        $lineId = $added['data']['groups'][0]['items'][0]['id'];
        $this->patchJson("/api/v1/ecommerce/cart/items/{$lineId}", ['quantity' => 5], self::A)->assertOk()->assertJsonPath('data.item_count', 6);
        $this->patchJson("/api/v1/ecommerce/cart/items/{$lineId}", ['quantity' => 500], self::A)->assertStatus(422);
        $this->patchJson("/api/v1/ecommerce/cart/items/{$lineId}", ['quantity' => 99], self::A)->assertStatus(422)->assertJsonValidationErrors('quantity'); // only 10 in stock

        $this->getJson('/api/v1/ecommerce/cart', self::A)->assertOk()->assertJsonPath('data.line_count', 2);
        $this->deleteJson("/api/v1/ecommerce/cart/items/{$lineId}", [], self::A)->assertOk()->assertJsonPath('data.line_count', 1);
        $this->postJson('/api/v1/ecommerce/cart/refresh-prices', [], self::A)->assertOk();
        $this->postJson('/api/v1/ecommerce/cart/clear', [], self::A)->assertOk()->assertJsonPath('data.line_count', 0);
    }

    public function test_a_cart_with_problems_reports_each_line_status(): void
    {
        $cara = $this->customer();
        Sanctum::actingAs($cara);
        $variants = $this->tee->variants;
        $mugSeller = $this->makeSeller('Mug House', self::ZONE_A, ['latitude' => 11.5, 'longitude' => 77.6]);
        $mug = $this->liveProduct($mugSeller, $this->tee->ecommerce_category_id, 'Mug', 50, ['One' => 4]);

        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variants[0]->id, 'quantity' => 2], self::A)->assertCreated();
        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variants[1]->id, 'quantity' => 3], self::A)->assertCreated();
        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variants[2]->id], self::A)->assertCreated();
        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $mug->variants->first()->id, 'quantity' => 2], self::A)->assertCreated();

        // Time passes: a sale empties one variant, another is down to 1 unit, a price rises, the mug seller closes.
        $variants[0]->update(['stock_qty' => 0]);
        $variants[1]->update(['stock_qty' => 1]);
        $variants[2]->update(['price' => $variants[2]->price + 50]);
        $mugSeller->update(['is_open' => false]);

        $json = $this->getJson('/api/v1/ecommerce/cart', self::A)->assertOk()->json();
        $this->dump('cart_with_issues', $json);

        $this->assertFalse($json['data']['checkout_ready']);
        $this->assertTrue($json['data']['has_issues']);
        $statuses = collect($json['data']['groups'])->flatMap(fn ($g) => $g['items'])->pluck('status', 'variant_id');
        $this->assertSame('out_of_stock', $statuses[$variants[0]->id]);
        $this->assertSame('insufficient_stock', $statuses[$variants[1]->id]);
        $this->assertSame('ok', $statuses[$variants[2]->id]);
        $this->assertSame('seller_closed', $statuses[$mug->variants->first()->id]);
        $changed = collect($json['data']['groups'])->flatMap(fn ($g) => $g['items'])->firstWhere('variant_id', $variants[2]->id);
        $this->assertTrue($changed['price_changed']);

        $this->dump('cart_add_stock_error', $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variants[1]->id, 'quantity' => 5], self::A)->assertStatus(422)->json());
        $this->dump('cart_add_not_serviceable', $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variants[2]->id], self::B)->assertStatus(422)->json());
    }

    public function test_one_customer_cannot_touch_anothers_cart_line(): void
    {
        $cara = $this->customer();
        Sanctum::actingAs($cara);
        $added = $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $this->tee->variants->first()->id], self::A)->json();
        $lineId = $added['data']['groups'][0]['items'][0]['id'];

        $dan = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Dan']));
        Sanctum::actingAs($dan);
        $this->deleteJson("/api/v1/ecommerce/cart/items/{$lineId}", [], self::A)->assertNotFound();
        $this->getJson('/api/v1/ecommerce/cart', self::A)->assertOk()->assertJsonPath('data.line_count', 0);
    }
}
