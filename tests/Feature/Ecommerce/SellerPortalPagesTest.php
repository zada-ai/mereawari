<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceStoreOwner;

/**
 * The seller web portal's order, return, earnings and review pages: they render for a seller who may use them, refuse
 * everyone else, and their data and actions are the very same rules the store app gets.
 */
class SellerPortalPagesTest extends EcommerceReturnTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The portal middleware insists the owner holds the store_owner role.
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
        // The shared auth props read the user's admin profile; the stub table the base class made has no user column.
        if (Schema::hasTable('admin_details') && ! Schema::hasColumn('admin_details', 'user_id')) {
            Schema::table('admin_details', fn ($t) => $t->unsignedInteger('user_id')->nullable());
        }
        // A picture URL on every user keeps the shared auth props from looking up the user's admin / agent profiles.
        Schema::table('users', fn ($t) => $t->string('profile_picture')->default('https://example.test/p.png'));
        Schema::table('users', fn ($t) => $t->string('gender')->nullable());
        // Inertia shares the landing-page module list with every page; it needs core tables this stub schema does not have.
        $this->app->instance(\App\Services\Landing\LandingModuleCatalog::class, new class extends \App\Services\Landing\LandingModuleCatalog
        {
            public function forLocale(?string $locale): array
            {
                return [];
            }
        });
        // Inertia shares a few third-party settings with every page.
        Schema::create('third_party_settings', function ($t) {
            $t->increments('id');
            $t->string('module')->nullable();
            $t->string('name')->nullable();
            $t->text('value')->nullable();
            $t->timestamps();
        });
    }

    private function makeOwner(\App\Models\User|int $user): EcommerceStoreOwner
    {
        $id = $user instanceof \App\Models\User ? $user->id : $user;
        $owner = EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        DB::table('role_user')->insertOrIgnore(['role_id' => 1, 'user_id' => $id]);

        return $owner;
    }

    private function asSeller(): void
    {
        $this->makeOwner($this->seller->user_id);
        $this->app->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($this->seller->user_id));
    }

    private function page(string $url)
    {
        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
    }

    public function test_the_four_pages_render_for_the_seller_with_their_portal_props(): void
    {
        $this->asSeller();

        foreach (['orders', 'returns', 'reviews', 'earnings'] as $name) {
            $res = $this->page("/ecommerce/store/{$name}")->assertOk();
            $this->assertSame("ecommerce/store/{$name}", $res->json('component'), $name);
            $this->assertTrue($res->json('props.storePortal.canManageOrders'), $name);
        }
    }

    public function test_a_customer_or_a_stranger_gets_nothing(): void
    {
        Sanctum::actingAs($this->user);
        foreach (['orders', 'returns', 'reviews', 'earnings'] as $name) {
            $this->page("/ecommerce/store/{$name}")->assertForbidden();
            $this->getJson("/ecommerce/store/data/{$name}")->assertForbidden();
        }
    }

    public function test_orders_staff_see_orders_but_not_the_money(): void
    {
        $this->asSeller();
        $owner = EcommerceStoreOwner::query()->where('user_id', $this->seller->user_id)->firstOrFail();
        $staffUser = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Olly', 'mobile' => '8'.random_int(1000000, 9999999)]));
        $staffId = DB::table('ecommerce_store_staff')->insertGetId([
            'ecommerce_store_owner_id' => $owner->id, 'user_id' => $staffUser->id, 'role' => 'orders_staff', 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ecommerce_store_staff_branches')->insert(['ecommerce_store_staff_id' => $staffId, 'ecommerce_store_id' => $this->seller->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->app->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        Sanctum::actingAs($staffUser);

        $this->page('/ecommerce/store/orders')->assertOk();
        $this->getJson('/ecommerce/store/data/orders')->assertOk();
        $this->page('/ecommerce/store/earnings')->assertForbidden();
        $this->getJson('/ecommerce/store/data/earnings')->assertForbidden();
        $this->getJson('/ecommerce/store/data/payouts')->assertForbidden();
        // and the store app's endpoint no longer hands them the money either
        $this->getJson('/api/v1/ecommerce/store/earnings')->assertForbidden();
    }

    public function test_orders_list_and_walk_a_share_through_confirm_and_pack(): void
    {
        $order = $this->place('cod', 1);
        $sub = $order->subOrders[0];
        $this->asSeller();

        $list = $this->getJson('/ecommerce/store/data/orders?tab=new')->assertOk();
        $this->assertSame([$sub->id], collect($list->json('data'))->pluck('id')->all());
        $this->assertSame(1, $list->json('meta.counts.new'));

        $this->postJson("/ecommerce/store/data/orders/{$sub->id}/confirm")->assertOk();
        $this->postJson("/ecommerce/store/data/orders/{$sub->id}/confirm")->assertStatus(409);
        $this->assertSame([], $this->getJson('/ecommerce/store/data/orders?tab=new')->json('data'));
        $this->postJson("/ecommerce/store/data/orders/{$sub->id}/pack")->assertOk();
        $this->assertSame('awaiting_courier', (string) ($sub->fresh()->status->value ?? $sub->fresh()->status));
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $sub = $this->place('cod', 1)->subOrders[0];
        $this->asSeller();

        $this->postJson("/ecommerce/store/data/orders/{$sub->id}/reject", [])->assertStatus(422);
        $this->postJson("/ecommerce/store/data/orders/{$sub->id}/reject", ['reason' => 'Out of stock'])->assertOk();
    }

    public function test_another_sellers_order_is_not_found_and_not_listed(): void
    {
        $sub = $this->place('cod', 1)->subOrders[0];
        // a second, unrelated seller
        $other = $this->makeSeller('Other Shop');
        $this->makeOwner($other->user_id);
        $this->app->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($other->user_id));

        $this->assertSame([], $this->getJson('/ecommerce/store/data/orders?tab=new')->json('data'));
        $this->postJson("/ecommerce/store/data/orders/{$sub->id}/confirm")->assertStatus(404);
    }

    public function test_returns_inbox_shows_the_request_and_the_seller_can_answer_it(): void
    {
        $sub = $this->delivered();
        $return = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        $this->asSeller();

        $list = $this->getJson('/ecommerce/store/data/returns?tab=action')->assertOk();
        $this->assertSame([$return->id], collect($list->json('data'))->pluck('id')->all());
        $this->assertTrue($list->json('data.0.can_approve'));

        $this->postJson("/ecommerce/store/data/returns/{$return->id}/reject", ['reason' => 'x'])->assertStatus(422);
        $this->postJson("/ecommerce/store/data/returns/{$return->id}/approve")->assertOk();
        $this->postJson("/ecommerce/store/data/returns/{$return->id}/approve")->assertStatus(409);
    }

    public function test_earnings_and_payouts_are_the_sellers_own(): void
    {
        $this->delivered();
        $this->asSeller();

        $json = $this->getJson('/ecommerce/store/data/earnings')->assertOk()->json('data');
        $this->assertArrayHasKey('summary', $json);
        $this->assertNotEmpty($json['entries']);
        $this->getJson('/ecommerce/store/data/payouts')->assertOk()->assertJsonPath('data', []);
    }

    public function test_reviews_and_questions_are_listed_and_answered(): void
    {
        $this->delivered();
        $review = $this->reviews()->create($this->user, $this->teeItem, 3, 'Ok', 'Fine');
        $question = $this->reviews()->ask($this->user, (int) $this->variant()->ecommerce_product_id, 'Does it shrink?');
        $this->asSeller();

        $list = $this->getJson('/ecommerce/store/data/reviews')->assertOk();
        $this->assertSame([$review->id], collect($list->json('data'))->pluck('id')->all());
        $this->postJson("/ecommerce/store/data/reviews/{$review->id}/reply", ['body' => 'x'])->assertStatus(422);
        $this->postJson("/ecommerce/store/data/reviews/{$review->id}/reply", ['body' => 'Thank you'])->assertOk();

        $this->assertSame([$question->id], collect($this->getJson('/ecommerce/store/data/questions')->json('data'))->pluck('id')->all());
        $this->postJson("/ecommerce/store/data/questions/{$question->id}/answer", ['answer' => 'A little'])->assertOk();
    }

    private function reviews(): \Modules\Ecommerce\Services\EcommerceReviewService
    {
        return app(\Modules\Ecommerce\Services\EcommerceReviewService::class);
    }
}
