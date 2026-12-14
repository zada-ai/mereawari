<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Services\EcommerceProductService;

class SellerVariantListApiTest extends EcommerceTestCase
{
    private EcommerceStore $store;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => '1']);
        Setting::query()->updateOrCreate(['name' => 'ecommerce_low_stock_threshold'], ['value' => '5']);

        $this->store = $this->makeSeller('Lister');
        EcommerceStoreOwner::query()->create(['user_id' => $this->store->user_id, 'approve' => true, 'active' => true, 'status' => 'approved']);
        $this->user = User::query()->findOrFail($this->store->user_id);
        Sanctum::actingAs($this->user);
    }

    private function product(EcommerceStore $store, string $name, array $stocks): void
    {
        $category = \Modules\Ecommerce\Models\EcommerceCategory::query()->firstOrCreate(['name' => 'Cat']);
        $service = app(EcommerceProductService::class);
        $payload = $this->productPayload($category->id, ['name' => $name]);
        $payload['options'] = [['name' => 'Size', 'values' => array_keys($stocks)]];
        $payload['variants'] = [];
        foreach ($stocks as $size => $stock) {
            $payload['variants'][] = ['sku' => strtoupper($name).'-'.$size, 'price' => 10, 'stock_qty' => $stock, 'options' => [$size]];
        }
        $service->save($store, $service->validate($payload, $store));
    }

    private function list(array $query = []): array
    {
        $response = $this->getJson('/api/v1/ecommerce/store/catalog/variants?'.http_build_query($query));
        $response->assertOk();

        return $response->json();
    }

    public function test_lists_variants_with_their_stock_and_threshold(): void
    {
        $this->product($this->store, 'Tee', ['S' => 20, 'M' => 3, 'L' => 0]);

        $body = $this->list();

        $this->assertSame(3, $body['meta']['total']);
        $this->assertSame(5, $body['meta']['low_stock_threshold']);
        $row = collect($body['data'])->firstWhere('sku', 'TEE-M');
        $this->assertSame('M', $row['label']);
        $this->assertSame('Tee', $row['product_name']);
        $this->assertSame(3, $row['available_qty']);
    }

    public function test_low_and_out_filters_and_ordering(): void
    {
        $this->product($this->store, 'Tee', ['S' => 20, 'M' => 3, 'L' => 0, 'XL' => 5]);

        $low = $this->list(['filter' => 'low'])['data'];
        $this->assertSame(['TEE-M', 'TEE-XL'], array_column($low, 'sku'), 'low = 1..threshold, least stock first');

        $out = $this->list(['filter' => 'out'])['data'];
        $this->assertSame(['TEE-L'], array_column($out, 'sku'));
    }

    public function test_held_units_count_against_available(): void
    {
        $this->product($this->store, 'Tee', ['S' => 8]);
        $variant = EcommerceProductVariant::query()->where('sku', 'TEE-S')->first();
        $variant->update(['reserved_qty' => 4]);

        $low = $this->list(['filter' => 'low'])['data'];
        $this->assertSame(['TEE-S'], array_column($low, 'sku'));
        $this->assertSame(4, $low[0]['available_qty']);
        $this->assertSame(8, $low[0]['stock_qty']);
    }

    public function test_search_by_sku_or_product_name(): void
    {
        $this->product($this->store, 'Tee', ['S' => 1]);
        $this->product($this->store, 'Mug', ['S' => 1]);

        $this->assertSame(['MUG-S'], array_column($this->list(['q' => 'mug'])['data'], 'sku'));
        $this->assertSame(['TEE-S'], array_column($this->list(['q' => 'TEE-S'])['data'], 'sku'));
    }

    public function test_other_sellers_variants_are_never_listed(): void
    {
        $other = $this->makeSeller('Other');
        $this->product($other, 'Secret', ['S' => 1]);
        $this->product($this->store, 'Mine', ['S' => 1]);

        $skus = array_column($this->list()['data'], 'sku');
        $this->assertSame(['MINE-S'], $skus);
    }

    public function test_deleted_products_and_variants_are_not_listed(): void
    {
        $this->product($this->store, 'Gone', ['S' => 1]);
        $product = \Modules\Ecommerce\Models\EcommerceProduct::query()->where('name', 'Gone')->first();
        app(EcommerceProductService::class)->delete($product);

        $this->assertSame([], $this->list()['data']);
    }

    public function test_a_user_who_is_not_a_seller_is_refused(): void
    {
        $id = \Illuminate\Support\Facades\DB::table('users')->insertGetId(['name' => 'Customer']);
        Sanctum::actingAs(User::query()->findOrFail($id));

        $this->getJson('/api/v1/ecommerce/store/catalog/variants')->assertStatus(403);
    }

    public function test_an_anonymous_request_is_refused(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/ecommerce/store/catalog/variants', ['Authorization' => ''])->assertStatus(401);
    }
}
