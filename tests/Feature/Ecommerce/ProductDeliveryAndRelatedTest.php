<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceDeliveryEstimateService;
use Modules\Ecommerce\Services\EcommerceDiscoveryService;

/**
 * The product page's extras: the delivery & COD estimate for the customer's location, and "You may also like".
 */
class ProductDeliveryAndRelatedTest extends EcommerceTestCase
{
    private const A = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];   // zone A

    private const B = ['X-Ecommerce-Lat' => '28.61', 'X-Ecommerce-Lng' => '77.20'];   // zone B

    private EcommerceStore $seller;

    private int $fashion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeZones();
        $this->fakeShipping();   // every quote: fee 40, 3.2 km
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => '1']);
        Cache::flush();
        // A seller with a location (so the courier can be quoted), 20 minutes to pack, no free-shipping threshold.
        $this->seller = $this->makeSeller('Shop', self::ZONE_A, ['latitude' => 12.9, 'longitude' => 77.5, 'preparation_time_mins' => 20]);
        $this->fashion = $this->makeCategory('Fashion')->id;
    }

    private function product(string $name, float $price = 100, ?EcommerceStore $store = null, ?int $categoryId = null, array $overrides = []): EcommerceProduct
    {
        return $this->liveProduct($store ?? $this->seller, $categoryId ?? $this->fashion, $name, $price, ['One' => 10], $overrides);
    }

    private function setting(string $name, string $value): void
    {
        Setting::query()->updateOrCreate(['name' => $name], ['value' => $value]);
    }

    /** @return array<string, mixed> */
    private function delivery(EcommerceProduct $p, string $query = '', array $headers = self::A): array
    {
        return $this->getJson("/api/v1/ecommerce/products/{$p->id}/delivery{$query}", $headers)->assertOk()->json('data');
    }

    // ---------------------------------------------------------------- delivery

    public function test_delivery_reports_the_courier_fee_distance_and_an_eta_from_packing_travel_and_buffer(): void
    {
        $data = $this->delivery($this->product('Tee'));

        $this->assertTrue($data['serviceable']);
        $this->assertEquals(40.0, $data['shipping_cost']);
        $this->assertEquals(40.0, $data['shipping_fee']);
        $this->assertFalse($data['free_shipping_applied']);
        $this->assertNull($data['free_shipping_threshold']);
        $this->assertNull($data['shipping_error']);
        $this->assertEquals(3.2, $data['distance_km']);
        $this->assertSame(20, $data['dispatch_in_mins']);
        // (20 packing + 3.2 km x 4 min + 30 buffer) = 62.8, rounded up to the next 5 minutes.
        $this->assertSame(65, $data['eta_mins']);
    }

    public function test_the_eta_follows_the_admin_settings_and_ignores_nonsense(): void
    {
        $product = $this->product('Tee');
        $this->setting('ecommerce_eta_minutes_per_km', '10');
        $this->setting('ecommerce_eta_buffer_mins', '0');
        $this->assertSame(55, $this->delivery($product)['eta_mins'], '20 + 32 + 0 = 52, up to 55');

        $this->setting('ecommerce_eta_minutes_per_km', 'fast');
        $this->setting('ecommerce_eta_buffer_mins', '-5');
        $this->assertSame(65, $this->delivery($product)['eta_mins'], 'bad values fall back to the defaults');
    }

    public function test_the_eta_arithmetic(): void
    {
        $svc = app(EcommerceDeliveryEstimateService::class);
        $this->assertSame(35, $svc->etaMinutes(0, 1.0), '0 + 4 + 30 = 34 -> 35');
        $this->assertSame(30, $svc->etaMinutes(0, 0.0), 'a buffer only');
        $this->assertSame(160, $svc->etaMinutes(60, 17.0), '60 + 68 + 30 = 158 -> 160');
    }

    public function test_free_shipping_applies_once_the_price_meets_the_sellers_threshold(): void
    {
        $this->seller->update(['free_shipping_threshold' => 100]);
        $exact = $this->product('Exact', 100);
        $under = $this->product('Under', 99);

        $free = $this->delivery($exact);
        $this->assertTrue($free['free_shipping_applied']);
        $this->assertEquals(0.0, $free['shipping_fee']);
        $this->assertEquals(40.0, $free['shipping_cost'], 'the real courier cost is still reported');
        $this->assertEquals(100.0, $free['free_shipping_threshold']);

        $paid = $this->delivery($under);
        $this->assertFalse($paid['free_shipping_applied']);
        $this->assertEquals(40.0, $paid['shipping_fee']);
    }

    public function test_quantity_and_variant_change_what_the_threshold_is_compared_with(): void
    {
        $this->seller->update(['free_shipping_threshold' => 100]);
        $product = $this->liveProduct($this->seller, $this->fashion, 'Two sizes', 60, ['S' => 10, 'M' => 10]);
        $dear = $product->variants()->where('sku', 'like', '%-M')->first();
        $dear->update(['price' => 120]);

        $this->assertFalse($this->delivery($product)['free_shipping_applied'], 'the cheapest in-stock variant (60) is the default');
        $this->assertTrue($this->delivery($product, '?quantity=2')['free_shipping_applied'], '2 x 60 reaches 100');
        $this->assertTrue($this->delivery($product, "?variant_id={$dear->id}")['free_shipping_applied'], 'a chosen variant is priced by itself');
    }

    public function test_a_failed_courier_quote_reports_the_reason_instead_of_failing_the_page(): void
    {
        $this->fakeShipping([12 => null]);   // no rate for a pick-up at latitude 12.x
        $data = $this->delivery($this->product('Tee'));

        $this->assertTrue($data['serviceable']);
        $this->assertSame('shipping_unavailable', $data['shipping_error']);
        $this->assertNull($data['shipping_fee']);
        $this->assertNull($data['shipping_cost']);
        $this->assertNull($data['eta_mins']);
        $this->assertSame(20, $data['dispatch_in_mins'], 'what the seller controls is still known');
    }

    public function test_a_seller_without_a_location_cannot_be_quoted(): void
    {
        $nowhere = $this->makeSeller('No Pin', self::ZONE_A);
        $data = $this->delivery($this->product('Tee', 100, $nowhere));

        $this->assertSame('shipping_unavailable', $data['shipping_error']);
        $this->assertNull($data['eta_mins']);
    }

    public function test_cash_on_delivery_is_on_for_guests_and_limited_for_new_customers_over_the_limit(): void
    {
        $dear = $this->product('Expensive', 3000);
        $cheap = $this->product('Cheap', 500);

        $this->assertTrue($this->delivery($dear)['cod']['available'], 'guests see the general offer; the rules apply at checkout');

        Sanctum::actingAs(User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara'])));
        $over = $this->delivery($dear)['cod'];
        $this->assertFalse($over['available']);
        $this->assertStringContainsString('Cash on delivery is available up to', $over['reason']);
        $this->assertTrue($this->delivery($cheap)['cod']['available']);
    }

    public function test_cash_on_delivery_counts_the_fee_and_handling_in_the_total(): void
    {
        $this->seller->update(['handling_fee' => 30]);
        $product = $this->product('Edge', 1950);   // 1950 + 30 handling + 40 shipping = 2020 > 2000

        Sanctum::actingAs(User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara'])));
        $this->assertFalse($this->delivery($product)['cod']['available']);

        $this->seller->update(['free_shipping_threshold' => 1000]);   // free shipping -> 1980
        $this->assertTrue($this->delivery($product)['cod']['available']);
    }

    public function test_delivery_is_zone_gated_and_validated(): void
    {
        $product = $this->product('Tee');

        $this->getJson("/api/v1/ecommerce/products/{$product->id}/delivery", self::B)->assertNotFound();
        $this->getJson("/api/v1/ecommerce/products/{$product->id}/delivery")->assertNotFound();
        $this->getJson('/api/v1/ecommerce/products/99999/delivery', self::A)->assertNotFound();
        $this->getJson("/api/v1/ecommerce/products/{$product->id}/delivery?quantity=0", self::A)->assertStatus(422);
        $this->getJson("/api/v1/ecommerce/products/{$product->id}/delivery?quantity=21", self::A)->assertStatus(422);
        $this->getJson("/api/v1/ecommerce/products/{$product->id}/delivery?variant_id=abc", self::A)->assertStatus(422);
    }

    public function test_the_response_carries_the_zone_meta_like_every_browse_call(): void
    {
        $product = $this->product('Tee');
        $json = $this->getJson("/api/v1/ecommerce/products/{$product->id}/delivery", self::A)->assertOk()->json();
        $this->assertTrue($json['meta']['serviceable']);
        $this->assertFalse($json['meta']['location_required']);
    }

    // ---------------------------------------------------------------- related

    /** @return list<string> */
    private function related(EcommerceProduct $p, string $query = '', array $headers = self::A): array
    {
        return array_column($this->getJson("/api/v1/ecommerce/products/{$p->id}/related{$query}", $headers)->assertOk()->json('data'), 'name');
    }

    public function test_related_goes_category_then_brand_then_seller(): void
    {
        $home = $this->makeCategory('Home')->id;
        $acme = $this->makeBrand('Acme');
        $other = $this->makeSeller('Other Shop', self::ZONE_A);
        $subject = $this->product('Subject', 100, null, null, ['brand_id' => $acme->id]);
        $this->product('Same Category', 100, $other);                                           // category (different seller, no brand)
        $this->product('Same Brand', 100, $other, $home, ['brand_id' => $acme->id]);            // brand
        $this->product('Same Seller', 100, null, $home);                                         // seller
        $this->product('Unrelated', 100, $other, $home);                                          // nothing in common

        $this->assertSame(['Same Category', 'Same Brand', 'Same Seller'], $this->related($subject));
    }

    public function test_within_a_group_the_best_rated_come_first_and_the_product_itself_never_appears(): void
    {
        $subject = $this->product('Subject');
        $loved = $this->product('Loved');
        $loved->forceFill(['rating_avg' => 4.5, 'rating_count' => 10])->save();
        $once = $this->product('Once Five');
        $once->forceFill(['rating_avg' => 5, 'rating_count' => 1])->save();
        $this->product('Unrated');

        $names = $this->related($subject);

        $this->assertSame(['Loved', 'Once Five', 'Unrated'], $names);
        $this->assertNotContains('Subject', $names);
    }

    public function test_related_is_capped_and_a_product_in_two_groups_appears_once(): void
    {
        $acme = $this->makeBrand('Acme');
        $subject = $this->product('Subject', 100, null, null, ['brand_id' => $acme->id]);
        for ($i = 1; $i <= 10; $i++) {
            $this->product("Item$i", 100, null, null, ['brand_id' => $acme->id]);   // matches category, brand AND seller
        }

        $this->assertCount(8, $this->related($subject), 'default cap');
        $this->assertCount(3, $this->related($subject, '?limit=3'));
        $this->assertSame(count($this->related($subject, '?limit=20')), count(array_unique($this->related($subject, '?limit=20'))));
    }

    public function test_related_only_shows_what_the_customer_can_buy_where_they_are(): void
    {
        $subject = $this->product('Subject');
        $this->liveProduct($this->makeSeller('Far Away', self::ZONE_B), $this->fashion, 'Far Tee');
        $closed = $this->product('Closed Seller Item', 100, $this->makeSeller('Closed', self::ZONE_A, ['is_open' => false]));
        $draft = $this->product('Draft', 100, null, null, ['status' => 'draft']);
        $this->product('Visible');

        $this->assertSame(['Visible'], $this->related($subject));
        $this->assertNotNull($closed);
        $this->assertNotNull($draft);
    }

    public function test_related_rows_are_ordinary_product_rows_ready_for_quick_add(): void
    {
        $subject = $this->product('Subject');
        $sibling = $this->product('Sibling');

        $row = $this->getJson("/api/v1/ecommerce/products/{$subject->id}/related", self::A)->assertOk()->json('data.0');

        $this->assertSame('Sibling', $row['name']);
        $this->assertSame(10, $row['available_qty']);
        $this->assertSame($sibling->variants()->first()->id, $row['default_variant_id']);
    }

    public function test_related_for_a_product_that_is_not_visible_is_a_404_and_validates_the_limit(): void
    {
        $subject = $this->product('Subject');
        $this->product('Other');

        $this->getJson("/api/v1/ecommerce/products/{$subject->id}/related", self::B)->assertNotFound();
        $this->getJson('/api/v1/ecommerce/products/99999/related', self::A)->assertNotFound();
        $this->getJson("/api/v1/ecommerce/products/{$subject->id}/related?limit=0", self::A)->assertStatus(422);
        $this->getJson("/api/v1/ecommerce/products/{$subject->id}/related?limit=21", self::A)->assertStatus(422);
        $this->assertSame([], app(EcommerceDiscoveryService::class)->related($subject->id, self::ZONE_B));
    }

    public function test_a_product_with_nothing_similar_has_an_empty_rail(): void
    {
        $this->assertSame([], $this->related($this->product('Alone')));
    }
}
