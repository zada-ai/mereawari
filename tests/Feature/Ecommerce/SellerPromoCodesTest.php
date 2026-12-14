<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommercePromoCode;
use Modules\Ecommerce\Models\EcommercePromoCodeUsage;
use Modules\Ecommerce\Models\EcommerceStoreOwner;

/** A seller's own promo codes in the web portal: only theirs, only their products, owners and managers only. */
class SellerPromoCodesTest extends EcommerceReturnTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('roles', function ($t) {
            $t->increments('id');
            $t->string('slug', 50)->unique();
            $t->string('name', 50);
            $t->timestamps();
        });
        Schema::create('role_user', function ($t) {
            $t->unsignedInteger('role_id');
            $t->unsignedInteger('user_id');
            $t->timestamps();
        });
        DB::table('roles')->insert(['slug' => 'store_owner', 'name' => 'Store owner']);
        if (Schema::hasTable('admin_details') && ! Schema::hasColumn('admin_details', 'user_id')) {
            Schema::table('admin_details', fn ($t) => $t->unsignedInteger('user_id')->nullable());
        }
        Schema::table('users', fn ($t) => $t->string('profile_picture')->default('https://example.test/p.png'));
        Schema::table('users', fn ($t) => $t->string('gender')->nullable());
        $this->app->instance(\App\Services\Landing\LandingModuleCatalog::class, new class extends \App\Services\Landing\LandingModuleCatalog
        {
            public function forLocale(?string $locale): array
            {
                return [];
            }
        });
        Schema::create('third_party_settings', function ($t) {
            $t->increments('id');
            $t->string('module')->nullable();
            $t->string('name')->nullable();
            $t->text('value')->nullable();
            $t->timestamps();
        });
    }

    private function actAsOwnerOf($store): void
    {
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $store->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        DB::table('role_user')->insertOrIgnore(['role_id' => 1, 'user_id' => $store->user_id]);
        $this->app->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($store->user_id));
    }

    private function actAsStaff(string $role): void
    {
        $owner = EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->seller->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        $user = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => $role, 'mobile' => '8'.random_int(1000000, 9999999)]));
        $staffId = DB::table('ecommerce_store_staff')->insertGetId([
            'ecommerce_store_owner_id' => $owner->id, 'user_id' => $user->id, 'role' => $role, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ecommerce_store_staff_branches')->insert(['ecommerce_store_staff_id' => $staffId, 'ecommerce_store_id' => $this->seller->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->app->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        Sanctum::actingAs($user);
    }

    private function body(array $o = []): array
    {
        return $o + ['code' => 'shop10', 'type' => 'percentage', 'value' => 10, 'per_user_limit' => 1, 'discount_target' => 'order', 'active' => true];
    }

    private function otherSeller(): \Modules\Ecommerce\Models\EcommerceStore
    {
        return $this->makeSeller('Other Shop', self::ZONE_A);
    }

    private function page(string $url)
    {
        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
    }

    public function test_the_page_renders_for_the_owner_and_the_menu_flag_is_on(): void
    {
        $this->actAsOwnerOf($this->seller);
        $res = $this->page('/ecommerce/store/promo-codes')->assertOk();
        $this->assertSame('ecommerce/store/promo-codes', $res->json('component'));
        $this->assertTrue($res->json('props.storePortal.canManagePromos'));
    }

    public function test_the_owner_creates_a_code_that_is_forced_onto_their_own_branch(): void
    {
        $this->actAsOwnerOf($this->seller);
        $cat = EcommerceCategory::query()->value('id');
        $mine = $this->liveProduct($this->seller, $cat, 'Cap', 40, ['One' => 5]);
        $other = $this->otherSeller();

        // Whatever the request says about a seller, the code is this branch's, and it is a seller-made code.
        $this->postJson('/ecommerce/store/promo-codes/store', $this->body([
            'seller_id' => $other->id, 'ecommerce_store_id' => $other->id, 'created_by_seller' => false,
            'show_as_offer' => true, 'title' => '10% off', 'product_ids' => [$mine->id], 'category_ids' => [$cat], 'max_discount_amount' => 50,
        ]))->assertCreated();

        $p = EcommercePromoCode::query()->sole();
        $this->assertSame('SHOP10', $p->code);
        $this->assertSame($this->seller->id, $p->ecommerce_store_id);
        $this->assertTrue($p->created_by_seller);
        $this->assertTrue($p->show_as_offer);
        $this->assertSame('10% off', $p->title);
        $this->assertEquals([$mine->id], $p->products()->pluck('ecommerce_products.id')->all());

        $row = $this->getJson('/ecommerce/store/promo-codes/list')->assertOk()->json('data.0');
        $this->assertSame('SHOP10', $row['code']);
        $this->assertTrue($row['can_edit']);
        $this->assertTrue($row['running']);
    }

    public function test_the_offer_shows_on_the_sellers_page_data_when_switched_on(): void
    {
        $this->actAsOwnerOf($this->seller);
        $this->postJson('/ecommerce/store/promo-codes/store', $this->body(['show_as_offer' => true, 'title' => 'Ten off']))->assertCreated();
        $offers = app(\Modules\Ecommerce\Services\EcommercePromoService::class)->offersFor([$this->seller->id]);
        $this->assertSame('SHOP10', $offers[$this->seller->id]['code']);
        $this->assertSame('Ten off', $offers[$this->seller->id]['text']);

        $id = EcommercePromoCode::query()->value('id');
        $this->postJson("/ecommerce/store/promo-codes/toggle/{$id}")->assertOk()->assertJsonPath('active', false);
        $this->assertSame([], app(\Modules\Ecommerce\Services\EcommercePromoService::class)->offersFor([$this->seller->id]));
    }

    public function test_seller_a_cannot_see_edit_or_switch_off_seller_bs_codes(): void
    {
        $other = $this->otherSeller();
        $theirs = EcommercePromoCode::query()->create(['code' => 'THEIRS', 'type' => 'flat', 'value' => 5, 'ecommerce_store_id' => $other->id, 'created_by_seller' => true]);
        $global = EcommercePromoCode::query()->create(['code' => 'GLOBAL', 'type' => 'flat', 'value' => 5]);
        $this->actAsOwnerOf($this->seller);
        $mine = EcommercePromoCode::query()->create(['code' => 'MINE', 'type' => 'flat', 'value' => 5, 'ecommerce_store_id' => $this->seller->id, 'created_by_seller' => true]);

        $this->assertSame(['MINE'], collect($this->getJson('/ecommerce/store/promo-codes/list')->json('data'))->pluck('code')->all());

        foreach ([$theirs, $global] as $foreign) {
            $this->postJson("/ecommerce/store/promo-codes/update/{$foreign->id}", $this->body(['value' => 99]))->assertNotFound();
            $this->postJson("/ecommerce/store/promo-codes/toggle/{$foreign->id}")->assertNotFound();
            $fresh = $foreign->fresh();
            $this->assertEquals(5, $fresh->value);
            $this->assertTrue($fresh->active);
        }

        // and the other way round
        $this->actAsOwnerOf($other);
        $this->postJson("/ecommerce/store/promo-codes/toggle/{$mine->id}")->assertNotFound();
        $this->assertTrue($mine->fresh()->active);
    }

    public function test_update_cannot_move_a_code_to_another_seller_and_toggle_switches_it(): void
    {
        $other = $this->otherSeller();
        $this->actAsOwnerOf($this->seller);
        $mine = EcommercePromoCode::query()->create(['code' => 'MINE', 'type' => 'flat', 'value' => 5, 'ecommerce_store_id' => $this->seller->id, 'created_by_seller' => true]);

        $this->postJson("/ecommerce/store/promo-codes/update/{$mine->id}", $this->body(['code' => 'mine', 'value' => 15, 'seller_id' => $other->id]))->assertOk();
        $fresh = $mine->fresh();
        $this->assertEquals(15, $fresh->value);
        $this->assertSame($this->seller->id, $fresh->ecommerce_store_id);
        $this->assertTrue($fresh->created_by_seller);

        $this->postJson("/ecommerce/store/promo-codes/toggle/{$mine->id}")->assertOk()->assertJsonPath('active', false);
        $this->postJson("/ecommerce/store/promo-codes/toggle/{$mine->id}")->assertOk()->assertJsonPath('active', true);
    }

    public function test_codes_the_admin_made_for_the_seller_are_listed_but_read_only(): void
    {
        $adminMade = EcommercePromoCode::query()->create(['code' => 'ADMIN5', 'type' => 'flat', 'value' => 5, 'ecommerce_store_id' => $this->seller->id]);
        EcommercePromoCodeUsage::query()->create(['ecommerce_promo_code_id' => $adminMade->id, 'user_id' => 1, 'ecommerce_order_id' => (string) \Illuminate\Support\Str::uuid(), 'discount_applied' => 3]);
        $this->actAsOwnerOf($this->seller);

        $row = $this->getJson('/ecommerce/store/promo-codes/list')->json('data.0');
        $this->assertSame('ADMIN5', $row['code']);
        $this->assertFalse($row['can_edit']);
        $this->assertSame(1, $row['uses']);
        $this->assertEquals(3, $row['discount_given']);
        $this->postJson("/ecommerce/store/promo-codes/update/{$adminMade->id}", $this->body())->assertNotFound();
        $this->postJson("/ecommerce/store/promo-codes/toggle/{$adminMade->id}")->assertNotFound();
    }

    public function test_only_owners_and_managers_may_use_it(): void
    {
        $code = EcommercePromoCode::query()->create(['code' => 'MINE', 'type' => 'flat', 'value' => 5, 'ecommerce_store_id' => $this->seller->id, 'created_by_seller' => true]);

        $this->actAsStaff('orders_staff');
        $this->page('/ecommerce/store/promo-codes')->assertForbidden();
        $this->getJson('/ecommerce/store/promo-codes/list')->assertForbidden();
        $this->getJson('/ecommerce/store/promo-codes/products')->assertForbidden();
        $this->postJson('/ecommerce/store/promo-codes/store', $this->body())->assertForbidden();
        $this->postJson("/ecommerce/store/promo-codes/update/{$code->id}", $this->body())->assertForbidden();
        $this->postJson("/ecommerce/store/promo-codes/toggle/{$code->id}")->assertForbidden();
        $this->assertTrue($code->fresh()->active);
        $this->assertSame(1, EcommercePromoCode::query()->count());

        foreach (['branch_manager', 'area_manager'] as $role) {
            $this->actAsStaff($role);
            $this->page('/ecommerce/store/promo-codes')->assertOk();
            $this->getJson('/ecommerce/store/promo-codes/list')->assertOk();
        }
        $this->postJson('/ecommerce/store/promo-codes/store', $this->body())->assertCreated();

        // a customer or stranger gets nothing
        Sanctum::actingAs($this->user);
        $this->page('/ecommerce/store/promo-codes')->assertForbidden();
        $this->getJson('/ecommerce/store/promo-codes/list')->assertForbidden();
    }

    public function test_a_branch_that_is_not_live_cannot_make_codes(): void
    {
        $this->seller->update(['approve' => false]);
        $this->actAsOwnerOf($this->seller);
        $this->postJson('/ecommerce/store/promo-codes/store', $this->body())->assertForbidden();
        $this->assertSame(0, EcommercePromoCode::query()->count());
    }

    public function test_bad_codes_are_refused_and_products_must_be_the_sellers_own(): void
    {
        $this->actAsOwnerOf($this->seller);
        $foreign = $this->liveProduct($this->otherSeller(), EcommerceCategory::query()->value('id'), 'Hat', 30, ['One' => 5]);
        EcommercePromoCode::query()->create(['code' => 'TAKEN', 'type' => 'flat', 'value' => 5]);

        foreach ([
            ['code' => 'TAKEN'], ['code' => 'ab'], ['code' => 'has space'], ['value' => 0], ['value' => 150], ['type' => 'flat', 'value' => -5], ['per_user_limit' => 0],
            ['discount_target' => 'nope'], ['type' => 'weird'], ['ends_at' => '2020-01-01', 'starts_at' => '2021-01-01'],
            ['product_ids' => [$foreign->id]], ['product_ids' => [999999]], ['category_ids' => [999999]],
        ] as $bad) {
            $this->postJson('/ecommerce/store/promo-codes/store', $this->body($bad))->assertStatus(422);
        }
        $this->assertSame(1, EcommercePromoCode::query()->count(), 'only the pre-existing code');

        // the product picker lists only this branch's products
        $this->liveProduct($this->seller, EcommerceCategory::query()->value('id'), 'Woolly Hat', 30, ['One' => 5]);
        $found = $this->getJson('/ecommerce/store/promo-codes/products?q=Hat')->assertOk()->json('data');
        $this->assertSame(['Woolly Hat'], array_column($found, 'name'));

        // and an edit cannot reach for another seller's product either
        $mine = EcommercePromoCode::query()->create(['code' => 'MINE', 'type' => 'flat', 'value' => 5, 'ecommerce_store_id' => $this->seller->id, 'created_by_seller' => true]);
        $this->postJson("/ecommerce/store/promo-codes/update/{$mine->id}", $this->body(['product_ids' => [$foreign->id]]))->assertStatus(422);
        $this->assertSame(0, $mine->products()->count());
    }
}
