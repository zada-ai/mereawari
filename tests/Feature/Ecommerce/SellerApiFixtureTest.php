<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceBrand;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Services\EcommerceProductService;

/**
 * Contract guard for the seller mobile app (remart-store). It asserts the exact response shapes
 * the Flutter models parse, and — when ECOMMERCE_DUMP_FIXTURES=<dir> is set — writes the real
 * JSON there so the app's contract test runs against what the server actually returns:
 *
 *   ECOMMERCE_DUMP_FIXTURES=../remart-store/test/features/ecommerce/fixtures php artisan test --filter=SellerApiFixtureTest
 */
class SellerApiFixtureTest extends EcommerceTestCase
{
    private EcommerceStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => '1']);
        Setting::query()->updateOrCreate(['name' => 'ecommerce_low_stock_threshold'], ['value' => '5']);

        $this->store = $this->makeSeller('Fixture Store');
        EcommerceStoreOwner::query()->create(['user_id' => $this->store->user_id, 'approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(User::query()->findOrFail($this->store->user_id));
    }

    private function dump(string $name, array $json): void
    {
        $dir = getenv('ECOMMERCE_DUMP_FIXTURES');
        if (! $dir) {
            return;
        }
        @mkdir($dir, 0777, true);
        file_put_contents(rtrim($dir, '/')."/{$name}.json", json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function seedCatalog(): EcommerceProduct
    {
        $brand = EcommerceBrand::query()->create(['name' => 'Northwind']);
        $fashion = $this->makeCategory('Fashion');
        $men = $this->makeCategory('Men', ['parent_id' => $fashion->id]);
        $service = app(EcommerceProductService::class);

        $payload = $this->productPayload($men->id, ['brand_id' => $brand->id, 'description' => 'Soft cotton tee', 'weight_grams' => 220, 'specs' => [['name' => 'Material', 'value' => 'Cotton']]]);
        $payload['variants'][1]['stock_qty'] = 2; // low
        $payload['variants'][2]['stock_qty'] = 0; // out
        $payload['variants'][0]['compare_at_price'] = 699;
        $tee = $service->save($this->store, $service->validate($payload, $this->store));

        $service->save($this->store, $service->validate($this->simplePayload($men->id, 'MUG-1', ['status' => 'draft']), $this->store));

        return $tee;
    }

    public function test_catalog_meta_shape(): void
    {
        $this->seedCatalog();
        $json = $this->getJson('/api/v1/ecommerce/store/catalog/meta')->assertOk()->json();
        $this->dump('catalog_meta', $json);

        $this->assertTrue($json['success']);
        $this->assertSame(['id', 'name', 'label', 'parent_id'], array_keys($json['data']['categories'][0]));
        $this->assertSame(['id', 'name', 'logo_url'], array_keys($json['data']['brands'][0]));
        $this->assertSame(['options' => 3, 'values' => 30, 'variants' => 100], $json['data']['limits']);
    }

    public function test_product_list_and_detail_shape(): void
    {
        $tee = $this->seedCatalog();

        $list = $this->getJson('/api/v1/ecommerce/store/catalog/products')->assertOk()->json();
        $this->dump('products_list', $list);
        $row = collect($list['data'])->firstWhere('id', $tee->id);
        $this->assertEqualsCanonicalizing(
            ['id', 'store_id', 'name', 'image_url', 'status', 'category', 'variant_count', 'price_min', 'price_max', 'stock_total', 'available_total', 'skus'],
            array_keys($row)
        );
        $this->assertSame(['current_page', 'last_page', 'per_page', 'total', 'has_more'], array_keys($list['meta']));

        $detail = $this->getJson("/api/v1/ecommerce/store/catalog/products/{$tee->id}")->assertOk()->json();
        $this->dump('product_detail', $detail);
        $d = $detail['data'];
        $this->assertSame(['Size', 'Colour'], array_column($d['options'], 'name'));
        $this->assertSame(['S', 'Red'], $d['variants'][0]['options']);
        $this->assertSame('S / Red', $d['variants'][0]['label']);
        $this->assertArrayHasKey('reserved_qty', $d['variants'][0]);
        $this->assertSame([['name' => 'Material', 'value' => 'Cotton']], $d['specs']);
    }

    public function test_stock_list_shape_and_low_out_filters(): void
    {
        $this->seedCatalog();

        $all = $this->getJson('/api/v1/ecommerce/store/catalog/variants')->assertOk()->json();
        $this->dump('stock_all', $all);
        $this->assertSame(5, $all['meta']['low_stock_threshold']);
        $this->assertEqualsCanonicalizing(
            ['id', 'product_id', 'product_name', 'product_status', 'image_url', 'sku', 'label', 'price', 'stock_qty', 'reserved_qty', 'available_qty', 'is_active'],
            array_keys($all['data'][0])
        );

        $low = $this->getJson('/api/v1/ecommerce/store/catalog/variants?filter=low')->assertOk()->json();
        $this->dump('stock_low', $low);
        $this->assertSame(['TEE-S-BLU', 'MUG-1'], array_column($low['data'], 'sku'), 'least stock first; 5 units is still "low"');

        $out = $this->getJson('/api/v1/ecommerce/store/catalog/variants?filter=out')->assertOk()->json();
        $this->dump('stock_out', $out);
        $this->assertSame(1, $out['meta']['total']);
    }

    public function test_stock_update_status_and_validation_error_shapes(): void
    {
        $tee = $this->seedCatalog();
        $variantId = $tee->variants()->first()->id;

        $stock = $this->postJson("/api/v1/ecommerce/store/catalog/variants/{$variantId}/stock", ['stock_qty' => 12])->assertOk()->json();
        $this->dump('stock_updated', $stock);
        $this->assertSame(['id', 'stock_qty', 'available_qty'], array_keys($stock['data']));

        $tee->variants()->first()->update(['reserved_qty' => 3]);
        $refused = $this->postJson("/api/v1/ecommerce/store/catalog/variants/{$variantId}/stock", ['stock_qty' => 1])->assertStatus(422)->json();
        $this->dump('stock_refused', $refused);
        $this->assertArrayHasKey('stock_qty', $refused['errors']);

        $status = $this->postJson("/api/v1/ecommerce/store/catalog/products/{$tee->id}/status", ['status' => 'hidden'])->assertOk()->json();
        $this->dump('status_updated', $status);
        $this->assertSame('hidden', $status['data']['status']);
        $this->assertSame('hidden', $tee->fresh()->status);

        $dup = $this->postJson('/api/v1/ecommerce/store/catalog/products', $this->simplePayload($tee->ecommerce_category_id, $tee->variants()->first()->sku))->assertStatus(422)->json();
        $this->dump('create_validation_error', $dup);
        $this->assertArrayHasKey('variants.0.sku', $dup['errors']);
    }

    public function test_dashboard_stats_and_session_shape(): void
    {
        $this->seedCatalog();

        $stats = $this->getJson('/api/v1/ecommerce/store/dashboard/stats')->assertOk()->json();
        $this->dump('dashboard_stats', $stats);
        $this->assertEqualsCanonicalizing(
            ['products_total', 'products_active', 'products_draft', 'products_hidden', 'variants_total', 'out_of_stock', 'low_stock', 'units_reserved'],
            array_keys($stats['data']['stats'])
        );
        $this->assertTrue($stats['data']['is_open']);
        $this->assertSame(1, $stats['data']['stats']['out_of_stock']);

        $me = $this->getJson('/api/v1/ecommerce/store/me')->assertOk()->json();
        $this->dump('me', $me);
        $this->assertSame(5, $me['low_stock_threshold']);
        $this->assertTrue($me['capabilities']['can_manage_inventory']);
        $this->assertArrayNotHasKey('can_use_pos', $me['capabilities']);
    }

    public function test_publishing_a_product_with_no_active_variant_is_refused(): void
    {
        $tee = $this->seedCatalog();
        $tee->variants()->update(['is_active' => false]);

        $this->postJson("/api/v1/ecommerce/store/catalog/products/{$tee->id}/status", ['status' => 'active'])->assertStatus(422);
        $this->postJson("/api/v1/ecommerce/store/catalog/products/{$tee->id}/status", ['status' => 'hidden'])->assertOk();
    }
}
