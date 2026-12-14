<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceProductService;

class ProductServiceTest extends EcommerceTestCase
{
    private EcommerceProductService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(EcommerceProductService::class);
    }

    private function create(array $payload, $store = null): EcommerceProduct
    {
        $store ??= $this->makeSeller();
        $data = $this->service->validate($payload, $store);

        return $this->service->save($store, $data);
    }

    public function test_creates_a_product_with_options_and_a_variant_per_combination(): void
    {
        $category = $this->makeCategory();
        $product = $this->create($this->productPayload($category->id));

        $this->assertTrue($product->has_variants);
        $this->assertCount(2, $product->options);
        $this->assertCount(4, $product->variants);
        $this->assertSame(['S / Red', 'S / Blue', 'M / Red', 'M / Blue'], $product->variants->map->optionLabel()->all());
        $this->assertSame(10, $product->variants->first()->stock_qty);
    }

    public function test_creates_a_simple_product_with_one_plain_variant(): void
    {
        $category = $this->makeCategory();
        $product = $this->create($this->simplePayload($category->id));

        $this->assertFalse($product->has_variants);
        $this->assertCount(0, $product->options);
        $this->assertCount(1, $product->variants);
        $this->assertSame('', $product->variants->first()->options_key);
    }

    public function test_rejects_a_simple_product_with_several_variants(): void
    {
        $category = $this->makeCategory();
        $payload = $this->simplePayload($category->id);
        $payload['variants'][] = ['sku' => 'MUG-2', 'price' => 1, 'stock_qty' => 1, 'options' => []];

        $this->expectException(ValidationException::class);
        $this->service->validate($payload, $this->makeSeller());
    }

    public function test_rejects_duplicate_option_combinations_and_unknown_values(): void
    {
        $category = $this->makeCategory();
        $seller = $this->makeSeller();

        $dup = $this->productPayload($category->id);
        $dup['variants'][1]['options'] = ['S', 'Red'];
        try {
            $this->service->validate($dup, $seller);
            $this->fail('duplicate combination accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('same combination', json_encode($e->errors()));
        }

        $unknown = $this->productPayload($category->id);
        $unknown['variants'][0]['options'] = ['XXL', 'Red'];
        $this->expectException(ValidationException::class);
        $this->service->validate($unknown, $seller);
    }

    public function test_a_variant_must_pick_a_value_for_every_option(): void
    {
        $category = $this->makeCategory();
        $payload = $this->productPayload($category->id);
        $payload['variants'][0]['options'] = ['S'];

        $this->expectException(ValidationException::class);
        $this->service->validate($payload, $this->makeSeller());
    }

    public function test_sku_must_be_unique_per_seller_but_can_repeat_across_sellers(): void
    {
        $category = $this->makeCategory();
        $a = $this->makeSeller('A');
        $b = $this->makeSeller('B');

        $this->create($this->simplePayload($category->id, 'SAME'), $a);
        $this->create($this->simplePayload($category->id, 'SAME'), $b); // other seller: fine

        $this->expectException(ValidationException::class);
        $this->service->validate($this->simplePayload($category->id, 'SAME'), $a);
    }

    public function test_updating_keeps_variant_ids_and_history(): void
    {
        $category = $this->makeCategory();
        $store = $this->makeSeller();
        $product = $this->create($this->productPayload($category->id), $store);
        $ids = $product->variants->pluck('id', 'sku');

        $payload = $this->service->present($product);
        $edit = $this->productPayload($category->id, ['name' => 'Classic Tee v2']);
        foreach ($edit['variants'] as $i => $v) {
            $edit['variants'][$i]['id'] = $ids[$v['sku']];
            $edit['variants'][$i]['price'] = 599;
        }
        $updated = $this->service->save($store, $this->service->validate($edit, $store, $product), $product);

        $this->assertSame('Classic Tee v2', $updated->name);
        $this->assertEquals($ids->values()->sort()->values()->all(), $updated->variants->pluck('id')->sort()->values()->all());
        $this->assertEquals(599.0, $updated->variants->first()->price);
        $this->assertNotEmpty($payload['variants']);
    }

    public function test_removed_variants_are_soft_deleted_and_free_their_sku(): void
    {
        $category = $this->makeCategory();
        $store = $this->makeSeller();
        $product = $this->create($this->productPayload($category->id), $store);

        $edit = $this->productPayload($category->id);
        $edit['variants'] = array_slice($edit['variants'], 0, 3); // drop M / Blue
        foreach ($edit['variants'] as $i => $v) {
            $edit['variants'][$i]['id'] = $product->variants[$i]->id;
        }
        $this->service->save($store, $this->service->validate($edit, $store, $product), $product);

        $this->assertSame(3, EcommerceProductVariant::query()->where('ecommerce_product_id', $product->id)->count());
        $this->assertSame(1, EcommerceProductVariant::onlyTrashed()->count());

        // The freed SKU can be taken again by a new product of the same seller.
        $this->create($this->simplePayload($category->id, 'TEE-M-BLU'), $store);
        $this->assertTrue(true);
    }

    public function test_adding_an_option_to_a_simple_product_keeps_its_variant(): void
    {
        $category = $this->makeCategory();
        $store = $this->makeSeller();
        $product = $this->create($this->simplePayload($category->id, 'MUG-1'), $store);
        $variantId = $product->variants->first()->id;

        $edit = $this->simplePayload($category->id, 'MUG-1');
        $edit['options'] = [['name' => 'Size', 'values' => ['Small', 'Large']]];
        $edit['variants'] = [
            ['id' => $variantId, 'sku' => 'MUG-1', 'price' => 150, 'stock_qty' => 5, 'options' => ['Small']],
            ['sku' => 'MUG-2', 'price' => 180, 'stock_qty' => 3, 'options' => ['Large']],
        ];
        $updated = $this->service->save($store, $this->service->validate($edit, $store, $product), $product);

        $this->assertTrue($updated->has_variants);
        $this->assertCount(2, $updated->variants);
        $this->assertTrue($updated->variants->contains('id', $variantId));
    }

    public function test_stock_cannot_be_set_below_units_held_by_open_orders(): void
    {
        $category = $this->makeCategory();
        $store = $this->makeSeller();
        $product = $this->create($this->simplePayload($category->id), $store);
        $product->variants->first()->update(['reserved_qty' => 3]);

        $edit = $this->simplePayload($category->id);
        $edit['variants'][0]['id'] = $product->variants->first()->id;
        $edit['variants'][0]['stock_qty'] = 2;

        $this->expectException(ValidationException::class);
        $this->service->validate($edit, $store, $product);
    }

    public function test_publishing_needs_an_active_variant(): void
    {
        $category = $this->makeCategory();
        $payload = $this->simplePayload($category->id);
        $payload['variants'][0]['is_active'] = false;

        $this->expectException(ValidationException::class);
        $this->service->validate($payload, $this->makeSeller());
    }

    public function test_compare_at_price_cannot_be_below_price(): void
    {
        $category = $this->makeCategory();
        $payload = $this->simplePayload($category->id);
        $payload['variants'][0]['compare_at_price'] = 100;

        $this->expectException(ValidationException::class);
        $this->service->validate($payload, $this->makeSeller());
    }

    public function test_deleting_a_product_frees_its_skus(): void
    {
        $category = $this->makeCategory();
        $store = $this->makeSeller();
        $product = $this->create($this->simplePayload($category->id, 'GONE'), $store);

        $this->service->delete($product);
        $this->assertNull(EcommerceProduct::query()->find($product->id));

        $again = $this->create($this->simplePayload($category->id, 'GONE'), $store);
        $this->assertNotNull($again->id);
    }

    public function test_option_limits_are_enforced(): void
    {
        $category = $this->makeCategory();
        $payload = $this->productPayload($category->id);
        $payload['options'] = array_map(fn ($i) => ['name' => "O$i", 'values' => ['a']], range(1, 4));

        $this->expectException(ValidationException::class);
        $this->service->validate($payload, $this->makeSeller());
    }

    public function test_category_options_are_a_depth_ordered_flat_list(): void
    {
        $fashion = $this->makeCategory('Fashion');
        $this->makeCategory('Shoes', ['parent_id' => $fashion->id]);
        $this->makeCategory('Electronics');

        $labels = array_column($this->service->categoryOptions(), 'label');
        $this->assertSame(['Electronics', 'Fashion', 'Fashion › Shoes'], $labels);
    }
}
