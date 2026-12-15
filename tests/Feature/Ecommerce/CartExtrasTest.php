<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommercePromoCode;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceCartService;

/**
 * What the redesigned cart page needs on top of the plain cart: list prices and savings, the free-delivery banner,
 * coupons applied in the cart, and "Related to your cart".
 */
class CartExtrasTest extends EcommerceTestCase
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
        $this->seller = $this->makeSeller('Shop', self::ZONE_A, ['latitude' => 12.9, 'longitude' => 77.5, 'preparation_time_mins' => 20]);
        $this->fashion = $this->makeCategory('Fashion')->id;
        $this->user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara']));
        Sanctum::actingAs($this->user);
    }

    private function product(string $name, float $price = 100, ?float $mrp = null, ?EcommerceStore $store = null, ?int $categoryId = null): EcommerceProduct
    {
        $p = $this->liveProduct($store ?? $this->seller, $categoryId ?? $this->fashion, $name, $price, ['One' => 10]);
        if ($mrp !== null) {
            $p->variants()->update(['compare_at_price' => $mrp]);
        }

        return $p->fresh('variants');
    }

    private function add(EcommerceProduct $p, int $qty = 1): void
    {
        app(EcommerceCartService::class)->addItem($this->user, $p->variants->first()->id, $qty, self::ZONE_A);
    }

    private function cart(): array
    {
        return $this->getJson('/api/v1/ecommerce/cart', self::H)->assertOk()->json('data');
    }

    private function promo(array $o = []): EcommercePromoCode
    {
        return EcommercePromoCode::query()->create($o + ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]);
    }

    // ---------------------------------------------------------------- prices and savings

    public function test_lines_carry_the_list_price_and_discount_percent_only_when_it_is_higher(): void
    {
        $this->add($this->product('Wallet', 80, 100));
        $this->add($this->product('Plain', 50));

        $items = collect($this->cart()['groups'][0]['items'])->keyBy('name');
        $this->assertEquals(100.0, $items['Wallet']['compare_at_price']);
        $this->assertSame(20, $items['Wallet']['discount_percent']);
        $this->assertNull($items['Plain']['compare_at_price']);
        $this->assertSame(0, $items['Plain']['discount_percent']);
    }

    public function test_savings_are_the_gap_between_list_prices_and_what_is_payable(): void
    {
        $this->add($this->product('Wallet', 80, 100), 2);   // pays 160, list 200
        $this->add($this->product('Plain', 50));            // pays 50, list 50

        $savings = $this->cart()['savings'];
        $this->assertEquals(250.0, $savings['mrp_total']);
        $this->assertEquals(40.0, $savings['discount_total']);
    }

    public function test_an_empty_cart_saves_nothing_and_has_no_banner(): void
    {
        $cart = $this->cart();
        $this->assertEquals(0.0, $cart['savings']['mrp_total']);
        $this->assertEquals(0.0, $cart['savings']['discount_total']);
        $this->assertNull($cart['free_delivery']);
        $this->assertNull($cart['promo_code']);
    }

    // ---------------------------------------------------------------- free delivery banner

    public function test_the_banner_is_absent_when_no_seller_offers_free_delivery(): void
    {
        $this->add($this->product('Tee'));

        $this->assertNull($this->cart()['free_delivery']);
    }

    public function test_the_banner_follows_the_seller_closest_to_free_delivery(): void
    {
        $this->seller->update(['free_shipping_threshold' => 500]);
        $near = $this->makeSeller('Near', self::ZONE_A, ['latitude' => 12.9, 'longitude' => 77.5, 'free_shipping_threshold' => 300]);
        $this->add($this->product('Tee', 100));                                  // 100 of 500 -> 400 to go
        $this->add($this->product('Mug', 200, null, $near));                     // 200 of 300 -> 100 to go

        $banner = $this->cart()['free_delivery'];
        $this->assertFalse($banner['reached']);
        $this->assertSame($near->id, $banner['seller_id']);
        $this->assertSame('Near', $banner['seller_name']);
        $this->assertEquals(100.0, $banner['remaining']);
        $this->assertEquals(300.0, $banner['threshold']);
        $this->assertEqualsWithDelta(0.6667, $banner['progress'], 0.0001);
    }

    public function test_the_banner_says_reached_once_every_seller_with_a_threshold_has_it(): void
    {
        $this->seller->update(['free_shipping_threshold' => 150]);
        $this->add($this->product('Tee', 100), 2);

        $banner = $this->cart()['free_delivery'];
        $this->assertTrue($banner['reached']);
        $this->assertEquals(0.0, $banner['remaining']);
        $this->assertEquals(1.0, $banner['progress']);
    }

    public function test_a_seller_without_a_threshold_does_not_hide_one_that_has_it(): void
    {
        $this->seller->update(['free_shipping_threshold' => 500]);
        $plain = $this->makeSeller('Plain', self::ZONE_A, ['latitude' => 12.9, 'longitude' => 77.5]);
        $this->add($this->product('Tee', 100));
        $this->add($this->product('Mug', 50, null, $plain));

        $banner = $this->cart()['free_delivery'];
        $this->assertSame($this->seller->id, $banner['seller_id']);
        $this->assertEquals(400.0, $banner['remaining']);
    }

    // ---------------------------------------------------------------- coupons in the cart

    public function test_offers_list_the_codes_and_say_which_work_for_this_cart(): void
    {
        $this->promo(['code' => 'TEN', 'title' => 'Ten off']);
        $this->promo(['code' => 'BIG', 'type' => 'flat', 'value' => 50, 'min_order_value' => 1000]);
        $this->add($this->product('Tee', 100), 2);

        $data = $this->getJson('/api/v1/ecommerce/cart/offers', self::H)->assertOk()->json('data');
        $offers = collect($data['offers'])->keyBy('code');
        $this->assertTrue($offers['TEN']['eligible']);
        $this->assertEquals(20.0, $offers['TEN']['estimated_discount']);
        $this->assertFalse($offers['BIG']['eligible']);
        $this->assertNotEmpty($offers['BIG']['reason']);
        $this->assertNull($data['applied']);
        $this->assertFalse($offers['TEN']['applied']);
    }

    public function test_applying_a_code_keeps_it_on_the_cart_and_shows_its_discount(): void
    {
        $this->promo(['code' => 'TEN']);
        $this->add($this->product('Tee', 100), 2);

        $data = $this->postJson('/api/v1/ecommerce/cart/promo', ['code' => 'ten'], self::H)->assertOk()->json('data');
        $this->assertSame('TEN', $data['applied']['code']);
        $this->assertEquals(20.0, $data['applied']['discount']);
        $this->assertTrue(collect($data['offers'])->firstWhere('code', 'TEN')['applied']);

        $this->assertSame('TEN', $this->cart()['promo_code']);
        $again = $this->getJson('/api/v1/ecommerce/cart/offers', self::H)->assertOk()->json('data');
        $this->assertSame('TEN', $again['applied']['code'], 'the choice survives a reload');
    }

    public function test_a_code_that_does_not_work_is_refused_with_the_reason_and_not_kept(): void
    {
        $this->promo(['code' => 'BIG', 'type' => 'flat', 'value' => 50, 'min_order_value' => 1000]);
        $this->add($this->product('Tee', 100));

        $this->postJson('/api/v1/ecommerce/cart/promo', ['code' => 'BIG'], self::H)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/ecommerce/cart/promo', ['code' => 'NOPE'], self::H)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->assertNull($this->cart()['promo_code']);
    }

    public function test_removing_the_code_clears_it(): void
    {
        $this->promo(['code' => 'TEN']);
        $this->add($this->product('Tee', 100));
        $this->postJson('/api/v1/ecommerce/cart/promo', ['code' => 'TEN'], self::H)->assertOk();

        $data = $this->deleteJson('/api/v1/ecommerce/cart/promo', [], self::H)->assertOk()->json('data');
        $this->assertNull($data['applied']);
        $this->assertNull($this->cart()['promo_code']);
    }

    public function test_clearing_the_cart_drops_the_code_too(): void
    {
        $this->promo(['code' => 'TEN']);
        $this->add($this->product('Tee', 100));
        $this->postJson('/api/v1/ecommerce/cart/promo', ['code' => 'TEN'], self::H)->assertOk();

        $this->postJson('/api/v1/ecommerce/cart/clear', [], self::H)->assertOk();
        $this->add($this->product('Tee2', 100));

        $this->assertNull($this->cart()['promo_code']);
    }

    public function test_offers_are_empty_not_an_error_for_an_empty_cart_or_without_a_location(): void
    {
        $this->promo(['code' => 'TEN']);

        $empty = $this->getJson('/api/v1/ecommerce/cart/offers', self::H)->assertOk()->json('data');
        $this->assertSame([], $empty['offers']);

        $this->add($this->product('Tee', 100));
        $noLocation = $this->getJson('/api/v1/ecommerce/cart/offers')->assertOk()->json('data');
        $this->assertSame([], $noLocation['offers']);
    }

    public function test_the_cart_endpoints_need_a_signed_in_customer(): void
    {
        $this->app['auth']->forgetGuards();
        $this->refreshApplication();
        $this->getJson('/api/v1/ecommerce/cart/offers', self::H)->assertUnauthorized();
        $this->getJson('/api/v1/ecommerce/cart/related', self::H)->assertUnauthorized();
    }

    // ---------------------------------------------------------------- checkout starts from the cart's coupon

    public function test_the_quote_starts_from_the_coupon_applied_in_the_cart(): void
    {
        $this->promo(['code' => 'TEN']);
        $this->add($this->product('Tee', 100), 2);
        $this->postJson('/api/v1/ecommerce/cart/promo', ['code' => 'TEN'], self::H)->assertOk();

        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', self::H)->assertOk()->json('data');
        $this->assertTrue($quote['promo']['applied']);
        $this->assertSame('TEN', $quote['promo']['code']);
        $this->assertEquals(20.0, $quote['totals']['discount_total']);
    }

    public function test_an_empty_promo_code_on_the_quote_means_none_even_with_one_in_the_cart(): void
    {
        $this->promo(['code' => 'TEN']);
        $this->add($this->product('Tee', 100), 2);
        $this->postJson('/api/v1/ecommerce/cart/promo', ['code' => 'TEN'], self::H)->assertOk();

        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote?promo_code=', self::H)->assertOk()->json('data');
        $this->assertNull($quote['promo']);
        $this->assertEquals(0.0, $quote['totals']['discount_total']);
    }

    // ---------------------------------------------------------------- quote carries list prices and an ETA

    public function test_the_quote_lines_carry_the_list_price_and_each_seller_an_eta(): void
    {
        $this->add($this->product('Wallet', 80, 100));

        $group = $this->getJson('/api/v1/ecommerce/checkout/quote', self::H)->assertOk()->json('data.groups.0');
        $this->assertEquals(100.0, $group['items'][0]['compare_at_price']);
        // The seller has 30 minutes to confirm, then 20 packing + the road (1.3 x the straight line, 4 min/km) + 30 buffer, to the next 5 minutes.
        $km = \Modules\Ecommerce\Support\EcommerceGeo::distanceKm(12.9, 77.5, 12.97, 77.59) * 1.3;
        $expected = 30 + app(\Modules\Ecommerce\Services\EcommerceDeliveryEstimateService::class)->etaMinutes(20, $km);
        $this->assertEqualsWithDelta($expected, $group['eta_mins'], 6);
        $this->assertNotNull($group['estimated_delivery_at']);
        $this->assertEqualsWithDelta($group['eta_mins'], (int) round(now()->diffInSeconds(\Carbon\Carbon::parse($group['estimated_delivery_at']), false) / 60), 2, 'the two say the same thing');
    }

    // ---------------------------------------------------------------- related to your cart

    public function test_related_comes_from_the_carts_categories_and_skips_what_is_in_it(): void
    {
        $shoes = $this->makeCategory('Shoes')->id;
        $inCart = $this->product('Tee', 100);
        $sameCat = $this->product('Shirt', 100);
        $this->product('Boot', 100, null, null, $shoes);   // another category: not related
        $this->add($inCart);

        $names = collect($this->getJson('/api/v1/ecommerce/cart/related', self::H)->assertOk()->json('data'))->pluck('name')->all();
        $this->assertSame(['Shirt'], $names);
        $this->assertNotContains('Tee', $names);
    }

    public function test_related_is_empty_for_an_empty_cart_and_hides_sold_out_products(): void
    {
        $this->product('Shirt', 100);
        $this->assertSame([], $this->getJson('/api/v1/ecommerce/cart/related', self::H)->assertOk()->json('data'));

        $this->add($this->product('Tee', 100));
        $gone = $this->product('Gone', 100);
        $gone->variants()->update(['stock_qty' => 0]);

        $names = collect($this->getJson('/api/v1/ecommerce/cart/related', self::H)->assertOk()->json('data'))->pluck('name')->all();
        $this->assertContains('Shirt', $names);
        $this->assertNotContains('Gone', $names);
    }
}
