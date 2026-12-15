<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommercePromoCode;

/** The admin page for promo codes: finance can change them, everyone with access can read, bad values are refused. */
class PromoCodeAdminTest extends EcommerceReturnTestCase
{
    private function adminWith(array $slugs): void
    {
        $this->app->instance('access', new class($slugs)
        {
            public function __construct(private array $slugs)
            {
            }

            public function hasPermissions(array $permissions, $requireAll = false): bool
            {
                return array_intersect($permissions, $this->slugs) !== [];
            }

            public function __call($name, $arguments)
            {
                return false;
            }
        });
        Sanctum::actingAs(\App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Staff'])));
    }

    private function body(array $o = []): array
    {
        return $o + ['code' => 'welcome10', 'type' => 'percentage', 'value' => 10, 'per_user_limit' => 1, 'discount_target' => 'order', 'active' => true];
    }

    public function test_finance_creates_a_code_with_scope_and_a_view_only_admin_cannot(): void
    {
        $cat = EcommerceCategory::query()->value('id');
        $product = $this->liveProduct($this->seller, $cat, 'Cap', 40, ['One' => 5]);

        $this->adminWith(['access-dashboard']);
        $this->postJson('/ecommerce/admin/promo-codes/store', $this->body())->assertForbidden();
        $this->getJson('/ecommerce/admin/promo-codes/list')->assertOk();

        $this->adminWith(['access-dashboard', 'ecommerce-finance']);
        $this->postJson('/ecommerce/admin/promo-codes/store', $this->body([
            'seller_id' => $this->seller->id, 'show_as_offer' => true, 'title' => '10% off', 'product_ids' => [$product->id], 'category_ids' => [$cat],
            'max_discount_amount' => 50, 'min_order_value' => 100, 'total_uses_limit' => 20,
        ]))->assertCreated();

        $p = EcommercePromoCode::query()->sole();
        $this->assertSame('WELCOME10', $p->code, 'codes are stored in capitals');
        $this->assertSame($this->seller->id, $p->ecommerce_store_id);
        $this->assertTrue($p->show_as_offer);
        $this->assertEquals([$product->id], $p->products()->pluck('ecommerce_products.id')->all());
        $this->assertEquals([$cat], $p->categories()->pluck('ecommerce_categories.id')->all());
        $this->assertSame(1, DB::table('ecommerce_admin_actions')->where('action', 'promo_create')->count());

        $row = $this->getJson('/ecommerce/admin/promo-codes/list')->json('data.0');
        $this->assertSame('WELCOME10', $row['code']);
        $this->assertSame('One', $row['seller_name']);
        $this->assertTrue($row['running']);
    }

    public function test_bad_codes_are_refused(): void
    {
        $this->adminWith(['access-dashboard', 'ecommerce-finance']);
        $other = $this->makeSeller('Other', self::ZONE_A);
        $foreign = $this->liveProduct($other, EcommerceCategory::query()->value('id'), 'Hat', 30, ['One' => 5]);
        EcommercePromoCode::query()->create(['code' => 'TAKEN', 'type' => 'flat', 'value' => 5]);

        foreach ([
            ['code' => 'TAKEN'], ['code' => 'ab'], ['code' => 'has space'], ['value' => 0], ['value' => 150], ['type' => 'flat', 'value' => -5], ['per_user_limit' => 0],
            ['ends_at' => '2020-01-01', 'starts_at' => '2021-01-01'], ['show_as_offer' => true], ['seller_id' => 99999],
            ['seller_id' => $this->seller->id, 'product_ids' => [$foreign->id]],
        ] as $bad) {
            $this->postJson('/ecommerce/admin/promo-codes/store', $this->body($bad))->assertStatus(422);
        }
        $this->assertSame(1, EcommercePromoCode::query()->count(), 'only the pre-existing code');
    }

    public function test_update_toggle_and_delete(): void
    {
        $this->adminWith(['access-dashboard', 'ecommerce-finance']);
        $p = EcommercePromoCode::query()->create(['code' => 'OLD', 'type' => 'percentage', 'value' => 5]);

        $this->postJson("/ecommerce/admin/promo-codes/update/{$p->id}", $this->body(['code' => 'old', 'value' => 15]))->assertOk();
        $this->assertEquals(15, $p->fresh()->value);
        $this->postJson("/ecommerce/admin/promo-codes/toggle/{$p->id}")->assertOk()->assertJsonPath('active', false);
        $this->assertFalse($p->fresh()->active);

        // Used by a customer: kept for the records.
        \Modules\Ecommerce\Models\EcommercePromoCodeUsage::query()->create(['ecommerce_promo_code_id' => $p->id, 'user_id' => 1, 'ecommerce_order_id' => (string) \Illuminate\Support\Str::uuid(), 'discount_applied' => 3]);
        $this->deleteJson("/ecommerce/admin/promo-codes/delete/{$p->id}")->assertStatus(422);
        $this->assertNotNull(EcommercePromoCode::query()->find($p->id));

        $free = EcommercePromoCode::query()->create(['code' => 'FREE', 'type' => 'flat', 'value' => 5]);
        $this->deleteJson("/ecommerce/admin/promo-codes/delete/{$free->id}")->assertOk();
        $this->assertNull(EcommercePromoCode::query()->find($free->id));
        $this->assertSame(3, DB::table('ecommerce_admin_actions')->whereIn('action', ['promo_update', 'promo_disable', 'promo_delete'])->count());
    }

    public function test_a_view_only_admin_cannot_change_or_delete_and_product_search_works(): void
    {
        $p = EcommercePromoCode::query()->create(['code' => 'KEEP', 'type' => 'flat', 'value' => 5]);
        $this->liveProduct($this->seller, EcommerceCategory::query()->value('id'), 'Woolly Hat', 30, ['One' => 5]);
        $this->adminWith(['access-dashboard']);

        $this->postJson("/ecommerce/admin/promo-codes/update/{$p->id}", $this->body())->assertForbidden();
        $this->postJson("/ecommerce/admin/promo-codes/toggle/{$p->id}")->assertForbidden();
        $this->deleteJson("/ecommerce/admin/promo-codes/delete/{$p->id}")->assertForbidden();
        $this->assertTrue($p->fresh()->active);

        $found = $this->getJson('/ecommerce/admin/promo-codes/products?q=Wool')->assertOk()->json('data');
        $this->assertSame('Woolly Hat', $found[0]['name']);
        $this->getJson('/ecommerce/admin/promo-codes/products?q=Wool&seller_id=999')->assertOk()->assertJsonCount(0, 'data');
    }
}
