<?php

namespace Tests\Feature\Ecommerce;

use Modules\Ecommerce\Exceptions\InsufficientStockException;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceInventoryService;
use Modules\Ecommerce\Services\EcommerceProductService;

class InventoryServiceTest extends EcommerceTestCase
{
    private EcommerceInventoryService $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inventory = app(EcommerceInventoryService::class);
    }

    /** @return array<int, EcommerceProductVariant> two single-variant products with stock 5 and 2 */
    private function variants(): array
    {
        $category = $this->makeCategory();
        $store = $this->makeSeller();
        $service = app(EcommerceProductService::class);
        $make = function (string $sku, int $stock) use ($service, $store, $category) {
            $payload = $this->simplePayload($category->id, $sku);
            $payload['name'] = $sku;
            $payload['variants'][0]['stock_qty'] = $stock;

            return $service->save($store, $service->validate($payload, $store))->variants->first();
        };

        return [$make('A', 5), $make('B', 2)];
    }

    private function fresh(EcommerceProductVariant $v): EcommerceProductVariant
    {
        return EcommerceProductVariant::withTrashed()->findOrFail($v->id);
    }

    public function test_reserve_holds_units_without_changing_stock(): void
    {
        [$a] = $this->variants();
        $this->inventory->reserve([$a->id => 3]);

        $a = $this->fresh($a);
        $this->assertSame(5, $a->stock_qty);
        $this->assertSame(3, $a->reserved_qty);
        $this->assertSame(2, $a->available_qty);
    }

    public function test_cannot_reserve_more_than_is_available(): void
    {
        [$a] = $this->variants();
        $this->inventory->reserve([$a->id => 4]);

        try {
            $this->inventory->reserve([$a->id => 2]);
            $this->fail('oversold');
        } catch (InsufficientStockException $e) {
            $this->assertSame(1, $e->available);
            $this->assertSame(2, $e->requested);
        }
        $this->assertSame(4, $this->fresh($a)->reserved_qty);
    }

    public function test_a_multi_item_reservation_is_all_or_nothing(): void
    {
        [$a, $b] = $this->variants();

        try {
            $this->inventory->reserve([$a->id => 2, $b->id => 3]); // B only has 2
            $this->fail('oversold');
        } catch (InsufficientStockException $e) {
            $this->assertSame($b->id, $e->variantId);
        }

        $this->assertSame(0, $this->fresh($a)->reserved_qty, 'the first line must be rolled back');
        $this->assertSame(0, $this->fresh($b)->reserved_qty);
    }

    public function test_inactive_variants_cannot_be_reserved(): void
    {
        [$a] = $this->variants();
        $a->update(['is_active' => false]);

        $this->expectException(InsufficientStockException::class);
        $this->inventory->reserve([$a->id => 1]);
    }

    public function test_release_returns_units_and_never_goes_negative(): void
    {
        [$a] = $this->variants();
        $this->inventory->reserve([$a->id => 2]);
        $this->inventory->release([$a->id => 5]);

        $this->assertSame(0, $this->fresh($a)->reserved_qty);
    }

    public function test_commit_consumes_stock_and_reservation(): void
    {
        [$a] = $this->variants();
        $this->inventory->reserve([$a->id => 2]);
        $this->inventory->commit([$a->id => 2]);

        $a = $this->fresh($a);
        $this->assertSame(3, $a->stock_qty);
        $this->assertSame(0, $a->reserved_qty);
        $this->assertSame(3, $a->available_qty);
    }

    public function test_restock_adds_units_back(): void
    {
        [$a] = $this->variants();
        $this->inventory->restock([$a->id => 4]);

        $this->assertSame(9, $this->fresh($a)->stock_qty);
    }

    public function test_release_and_commit_still_work_after_the_seller_deleted_the_variant(): void
    {
        $category = $this->makeCategory();
        $store = $this->makeSeller();
        $service = app(EcommerceProductService::class);
        $product = $service->save($store, $service->validate($this->simplePayload($category->id, 'DEL'), $store));
        $variant = $product->variants->first();

        $this->inventory->reserve([$variant->id => 2]);
        $service->delete($product);

        $this->inventory->release([$variant->id => 2]);
        $this->assertSame(0, $this->fresh($variant)->reserved_qty);

        // A deleted variant can no longer be sold.
        $this->expectException(InsufficientStockException::class);
        $this->inventory->reserve([$variant->id => 1]);
    }

    public function test_seller_cannot_set_stock_below_whats_reserved(): void
    {
        [$a] = $this->variants();
        $this->inventory->reserve([$a->id => 3]);

        try {
            $this->inventory->setStock($a->id, 2);
            $this->fail('allowed');
        } catch (InsufficientStockException $e) {
            $this->assertSame(3, $e->requested);
        }

        $this->assertSame(3, $this->inventory->setStock($a->id, 3)->stock_qty);
        $this->assertSame(10, $this->inventory->setStock($a->id, 10)->stock_qty);
    }
}
