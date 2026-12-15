<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use Mockery;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceInventoryService;
use Modules\Ecommerce\Services\EcommerceLowStockAlertService as Alerts;
use Modules\Ecommerce\Services\EcommerceProductService;

class LowStockAlertTest extends EcommerceTestCase
{
    /** @var array<int, array{0: string, 1: int}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Setting::query()->updateOrCreate(['name' => 'ecommerce_low_stock_threshold'], ['value' => '5']);

        $this->sent = [];
        $fake = Mockery::mock(Alerts::class);
        $fake->shouldReceive('notify')->andReturnUsing(function ($variant, $type, $available) {
            $this->sent[] = [$type, $available];
        });
        $this->app->instance(Alerts::class, $fake);
    }

    private function variant(int $stock): EcommerceProductVariant
    {
        $category = $this->makeCategory();
        $store = $this->makeSeller();
        $service = app(EcommerceProductService::class);
        $payload = $this->simplePayload($category->id, 'LOW-'.uniqid());
        $payload['variants'][0]['stock_qty'] = $stock;

        return $service->save($store, $service->validate($payload, $store))->variants->first();
    }

    public function test_crossing_rules(): void
    {
        $this->assertSame(Alerts::TYPE_LOW, Alerts::crossing(8, 5, 5));
        $this->assertSame(Alerts::TYPE_LOW, Alerts::crossing(6, 1, 5));
        $this->assertNull(Alerts::crossing(5, 4, 5), 'already low: no repeat alert');
        $this->assertNull(Alerts::crossing(9, 7, 5), 'still above the threshold');
        $this->assertSame(Alerts::TYPE_OUT, Alerts::crossing(3, 0, 5));
        $this->assertSame(Alerts::TYPE_OUT, Alerts::crossing(9, 0, 5), 'straight to zero is "out", not "low"');
        $this->assertNull(Alerts::crossing(0, 0, 5));
        $this->assertNull(Alerts::crossing(10, 3, 0), 'threshold 0 only alerts at zero');
        $this->assertSame(Alerts::TYPE_OUT, Alerts::crossing(2, 0, 0));
        $this->assertNull(Alerts::crossing(2, 8, 5), 'restocking never alerts');
    }

    public function test_a_sale_that_crosses_the_threshold_alerts_once(): void
    {
        $variant = $this->variant(8);
        $inventory = app(EcommerceInventoryService::class);

        $inventory->reserve([$variant->id => 2]); // 8 -> 6 available: still fine
        $this->assertSame([], $this->sent);

        $inventory->reserve([$variant->id => 1]); // 6 -> 5: crosses
        $this->assertSame([[Alerts::TYPE_LOW, 5]], $this->sent);

        $inventory->reserve([$variant->id => 1]); // 5 -> 4: already low
        $this->assertCount(1, $this->sent);

        $inventory->reserve([$variant->id => 4]); // 4 -> 0: now out
        $this->assertSame([Alerts::TYPE_OUT, 0], $this->sent[1]);
        $this->assertCount(2, $this->sent);
    }

    public function test_releasing_and_restocking_then_dropping_again_alerts_again(): void
    {
        $variant = $this->variant(6);
        $inventory = app(EcommerceInventoryService::class);

        $inventory->reserve([$variant->id => 2]); // 6 -> 4: low
        $this->assertCount(1, $this->sent);

        $inventory->release([$variant->id => 2]); // back to 6
        $this->assertCount(1, $this->sent);

        $inventory->reserve([$variant->id => 2]); // crosses again
        $this->assertCount(2, $this->sent);
    }

    public function test_a_seller_stock_edit_that_lowers_stock_alerts(): void
    {
        $variant = $this->variant(20);
        app(EcommerceInventoryService::class)->setStock($variant->id, 3);

        $this->assertSame([[Alerts::TYPE_LOW, 3]], $this->sent);
    }

    public function test_commit_of_already_reserved_units_does_not_alert_again(): void
    {
        $variant = $this->variant(6);
        $inventory = app(EcommerceInventoryService::class);
        $inventory->reserve([$variant->id => 3]); // 6 -> 3 available: low
        $this->assertCount(1, $this->sent);

        $inventory->commit([$variant->id => 3]); // stock 3, reserved 0: available unchanged
        $this->assertCount(1, $this->sent);
    }

    public function test_inactive_variants_never_alert(): void
    {
        $variant = $this->variant(8);
        $variant->update(['is_active' => false]);
        $this->sent = [];

        $variant->update(['stock_qty' => 1]);
        $this->assertSame([], $this->sent);
    }

    public function test_creating_a_variant_with_low_stock_does_not_alert(): void
    {
        $this->variant(2);
        $this->assertSame([], $this->sent);
    }

    public function test_the_stats_and_alerts_share_one_threshold(): void
    {
        Setting::query()->where('name', 'ecommerce_low_stock_threshold')->update(['value' => '9']);
        Setting::clearSettingsCache();

        $this->assertSame(9, \Modules\Ecommerce\Services\EcommerceCatalogStatsService::lowStockThreshold());
    }
}
