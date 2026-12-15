<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceWishlistItem;
use Modules\Ecommerce\Services\EcommerceWishlistService;

/**
 * P4: the wishlist. Product-level, idempotent, capped; the list shows only what can be bought here, the table keeps the
 * rest; "move to cart" moves what needs no choice and says why for the rest.
 */
class WishlistTest extends EcommerceTestCase
{
    private const H = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];

    private User $user;

    private EcommerceStore $seller;

    private int $fashion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeZones();
        $this->fakeShipping();
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => '1']);
        Cache::flush();
        $this->seller = $this->makeSeller('Shop', self::ZONE_A, ['latitude' => 12.9, 'longitude' => 77.5]);
        $this->fashion = $this->makeCategory('Fashion')->id;
        $this->user = $this->customer('Cara');
        Sanctum::actingAs($this->user);
    }

    private function customer(string $name): User
    {
        return User::query()->findOrFail(DB::table('users')->insertGetId(['name' => $name]));
    }

    private function product(string $name, array $stocks = ['One' => 10], ?EcommerceStore $store = null, ?int $categoryId = null): EcommerceProduct
    {
        return $this->liveProduct($store ?? $this->seller, $categoryId ?? $this->fashion, $name, 100, $stocks);
    }

    private function save(EcommerceProduct $p): void
    {
        $this->postJson('/api/v1/ecommerce/wishlist', ['product_id' => $p->id], self::H)->assertCreated();
    }

    /** @return list<string> */
    private function listed(string $query = ''): array
    {
        return collect($this->getJson('/api/v1/ecommerce/wishlist'.($query ? "?$query" : ''), self::H)->assertOk()->json('data'))->pluck('name')->all();
    }

    // ---------------------------------------------------------------- add / remove / ids

    public function test_saving_a_product_lists_it_and_its_id(): void
    {
        $tee = $this->product('Tee');
        $this->save($tee);

        $this->assertSame([$tee->id], $this->getJson('/api/v1/ecommerce/wishlist/ids', self::H)->assertOk()->json('data'));
        $this->assertSame(['Tee'], $this->listed());
    }

    public function test_saving_twice_is_a_no_op(): void
    {
        $tee = $this->product('Tee');
        $this->save($tee);
        $this->save($tee);

        $this->assertSame(1, EcommerceWishlistItem::query()->count());
    }

    public function test_an_unknown_or_inactive_product_cannot_be_saved(): void
    {
        $this->postJson('/api/v1/ecommerce/wishlist', ['product_id' => 99999], self::H)->assertStatus(422)->assertJsonValidationErrors('product_id');

        $draft = $this->product('Draft');
        $draft->update(['status' => 'draft']);
        $this->postJson('/api/v1/ecommerce/wishlist', ['product_id' => $draft->id], self::H)->assertStatus(422);
        $this->postJson('/api/v1/ecommerce/wishlist', [], self::H)->assertStatus(422);
    }

    public function test_the_cap_stops_a_201st_item_but_still_accepts_one_already_saved(): void
    {
        $tee = $this->product('Tee');
        $this->save($tee);
        $rows = [];
        for ($i = 0; $i < EcommerceWishlistService::MAX_ITEMS - 1; $i++) {
            $rows[] = ['user_id' => $this->user->id, 'ecommerce_product_id' => 100000 + $i, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('ecommerce_wishlist_items')->insert($rows);

        $this->save($tee);   // already there: fine
        $other = $this->product('Other');
        $this->postJson('/api/v1/ecommerce/wishlist', ['product_id' => $other->id], self::H)->assertStatus(422)->assertJsonValidationErrors('product_id');
    }

    public function test_removing_is_idempotent_and_leaves_other_items(): void
    {
        $tee = $this->product('Tee');
        $mug = $this->product('Mug');
        $this->save($tee);
        $this->save($mug);

        $this->deleteJson("/api/v1/ecommerce/wishlist/{$tee->id}", [], self::H)->assertOk();
        $this->deleteJson("/api/v1/ecommerce/wishlist/{$tee->id}", [], self::H)->assertOk();
        $this->assertSame(['Mug'], $this->listed());
    }

    public function test_customers_never_see_each_others_wishlist(): void
    {
        $tee = $this->product('Tee');
        $this->save($tee);

        Sanctum::actingAs($this->customer('Dan'));
        $this->assertSame([], $this->listed());
        $this->assertSame([], $this->getJson('/api/v1/ecommerce/wishlist/ids', self::H)->json('data') ?? []);
        $this->deleteJson("/api/v1/ecommerce/wishlist/{$tee->id}", [], self::H)->assertOk();

        Sanctum::actingAs($this->user);
        $this->assertSame(['Tee'], $this->listed(), 'Dan removing it changed nothing for Cara');
    }

    public function test_guests_are_refused(): void
    {
        $this->app['auth']->forgetGuards();
        $this->refreshApplication();
        $this->getJson('/api/v1/ecommerce/wishlist', self::H)->assertUnauthorized();
        $this->getJson('/api/v1/ecommerce/wishlist/ids', self::H)->assertUnauthorized();
        $this->postJson('/api/v1/ecommerce/wishlist', ['product_id' => 1], self::H)->assertUnauthorized();
        $this->postJson('/api/v1/ecommerce/wishlist/move-to-cart', [], self::H)->assertUnauthorized();
    }

    // ---------------------------------------------------------------- the list

    public function test_newest_saved_comes_first_and_pages_report_more(): void
    {
        $names = [];
        foreach (['A', 'B', 'C'] as $n) {
            $this->save($this->product($n));
            $names[] = $n;
        }

        $this->assertSame(['C', 'B', 'A'], $this->listed());
        $page1 = $this->getJson('/api/v1/ecommerce/wishlist?page=1', self::H)->assertOk();
        $this->assertSame(3, $page1->json('meta.total'));
        $this->assertFalse($page1->json('meta.has_more'));
    }

    public function test_what_cannot_be_bought_here_is_not_listed_but_is_kept_and_comes_back(): void
    {
        $tee = $this->product('Tee');
        $away = $this->makeSeller('Faraway', self::ZONE_B, ['latitude' => 28.6, 'longitude' => 77.2]);
        $far = $this->product('Far', ['One' => 5], $away);
        $closed = $this->makeSeller('Closed', self::ZONE_A, ['latitude' => 12.9, 'longitude' => 77.5]);
        $shut = $this->product('Shut', ['One' => 5], $closed);
        foreach ([$tee, $far, $shut] as $p) {
            $this->save($p);
        }
        $closed->update(['is_open' => false]);

        $this->assertSame(['Tee'], $this->listed());
        $this->assertSame(1, $this->getJson('/api/v1/ecommerce/wishlist', self::H)->json('meta.total'));
        $this->assertCount(3, $this->getJson('/api/v1/ecommerce/wishlist/ids', self::H)->json('data'), 'the hearts still know all three');

        $closed->update(['is_open' => true]);
        $this->assertSame(['Shut', 'Tee'], $this->listed(), 'the seller reopened');
    }

    public function test_a_sold_out_product_is_listed_as_sold_out(): void
    {
        $gone = $this->product('Gone', ['One' => 0]);
        $this->save($gone);

        $rows = $this->getJson('/api/v1/ecommerce/wishlist', self::H)->assertOk()->json('data');
        $this->assertSame('Gone', $rows[0]['name']);
        $this->assertFalse($rows[0]['in_stock']);
        $this->assertNull($rows[0]['default_variant_id']);
    }

    public function test_the_list_does_not_query_per_product(): void
    {
        foreach (range(1, 6) as $i) {
            $this->save($this->product("P$i"));
        }
        $this->listed();   // warms the category cache
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->listed();
        $six = count(DB::getQueryLog());

        foreach (range(7, 12) as $i) {
            $this->save($this->product("P$i"));
        }
        DB::flushQueryLog();
        $this->listed();
        $this->assertSame($six, count(DB::getQueryLog()), 'twice the items, the same number of queries');
    }

    // ---------------------------------------------------------------- move to cart

    public function test_a_single_variant_product_moves_to_the_cart_and_leaves_the_wishlist(): void
    {
        $tee = $this->product('Tee');
        $this->save($tee);

        $data = $this->postJson('/api/v1/ecommerce/wishlist/move-to-cart', ['product_ids' => [$tee->id]], self::H)->assertOk()->json('data');
        $this->assertSame([$tee->id], $data['moved']);
        $this->assertSame([], $data['skipped']);
        $this->assertSame(1, $data['cart']['item_count']);
        $this->assertSame([], $this->listed());
        $this->assertSame([], $this->getJson('/api/v1/ecommerce/wishlist/ids', self::H)->json('data') ?? []);
    }

    public function test_move_all_moves_what_needs_no_choice_and_reports_the_rest(): void
    {
        $simple = $this->product('Simple');
        $multi = $this->product('Multi', ['S' => 5, 'M' => 5]);
        $soldOut = $this->product('SoldOut', ['One' => 0]);
        foreach ([$simple, $multi, $soldOut] as $p) {
            $this->save($p);
        }

        $data = $this->postJson('/api/v1/ecommerce/wishlist/move-to-cart', [], self::H)->assertOk()->json('data');
        $this->assertSame([$simple->id], $data['moved']);
        $reasons = collect($data['skipped'])->pluck('reason', 'product_id');
        $this->assertSame('needs_choice', $reasons[$multi->id]);
        $this->assertSame('sold_out', $reasons[$soldOut->id]);
        $this->assertEqualsCanonicalizing(['Multi', 'SoldOut'], $this->listed(), 'the skipped ones stay saved');
    }

    public function test_moving_only_the_chosen_ones_leaves_the_rest_alone(): void
    {
        $a = $this->product('A');
        $b = $this->product('B');
        $this->save($a);
        $this->save($b);

        $data = $this->postJson('/api/v1/ecommerce/wishlist/move-to-cart', ['product_ids' => [$a->id]], self::H)->assertOk()->json('data');
        $this->assertSame([$a->id], $data['moved']);
        $this->assertSame(['B'], $this->listed());
    }

    public function test_a_product_that_is_not_on_the_wishlist_is_not_moved(): void
    {
        $a = $this->product('A');
        $data = $this->postJson('/api/v1/ecommerce/wishlist/move-to-cart', ['product_ids' => [$a->id]], self::H)->assertOk()->json('data');
        $this->assertSame([], $data['moved']);
        $this->assertSame(0, $data['cart']['item_count']);
    }

    public function test_a_cart_refusal_is_reported_per_item_not_as_an_error(): void
    {
        $tee = $this->product('Tee');
        $this->save($tee);
        // Another seller's zone is irrelevant here: fill the cart so the line cap refuses the next add.
        $cart = DB::table('ecommerce_carts')->insertGetId(['user_id' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
        $variants = [];
        for ($i = 0; $i < 50; $i++) {
            $p = $this->product(chr(65 + intdiv($i, 26)).chr(65 + $i % 26).'Item');
            $variants[] = $p->variants->first();
        }
        foreach ($variants as $v) {
            DB::table('ecommerce_cart_items')->insert(['ecommerce_cart_id' => $cart, 'ecommerce_product_variant_id' => $v->id, 'ecommerce_store_id' => $v->ecommerce_store_id, 'quantity' => 1, 'unit_price_snapshot' => 100, 'created_at' => now(), 'updated_at' => now()]);
        }

        $data = $this->postJson('/api/v1/ecommerce/wishlist/move-to-cart', [], self::H)->assertOk()->json('data');
        $this->assertSame([], $data['moved']);
        $this->assertSame('refused', $data['skipped'][0]['reason']);
        $this->assertNotEmpty($data['skipped'][0]['message']);
        $this->assertSame(['Tee'], $this->listed());
    }
}
