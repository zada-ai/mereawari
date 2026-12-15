<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Exceptions\EcommerceCheckoutException;
use Modules\Ecommerce\Exceptions\EcommerceShippingException;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceShippingQuoter;

/**
 * Checkout quote + atomic placement. Shipping is a fake rate card keyed by the seller's integer
 * latitude (sellers here sit at lat 10 and 11); the real Courier seam is covered by the MySQL probe.
 */
class CheckoutTest extends EcommerceTestCase
{
    private const A = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];

    private User $user;

    private $s1;

    private $s2;

    private EcommerceCartService $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeZones();
        $this->fakeShipping([]);
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => '1']);

        $this->user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara', 'mobile' => '9990001']));
        $this->cart = app(EcommerceCartService::class);

        $cat = $this->makeCategory('Fashion', ['commission_percent' => 10]);
        $this->s1 = $this->makeSeller('One', self::ZONE_A, ['latitude' => 10.5, 'longitude' => 77.5, 'handling_fee' => 5, 'free_shipping_threshold' => 500]);
        $this->s2 = $this->makeSeller('Two', self::ZONE_A, ['latitude' => 11.5, 'longitude' => 77.6]);
        $this->liveProduct($this->s1, $cat->id, 'Tee', 100, ['M' => 10]);
        $this->liveProduct($this->s2, $cat->id, 'Mug', 50, ['One' => 10]);
    }

    private function variantOf(string $name): EcommerceProductVariant
    {
        return EcommerceProductVariant::query()->whereHas('product', fn ($q) => $q->where('name', $name))->firstOrFail();
    }

    private function fill(int $tees = 2, int $mugs = 1): void
    {
        $this->cart->addItem($this->user, $this->variantOf('Tee')->id, $tees, self::ZONE_A);
        if ($mugs) {
            $this->cart->addItem($this->user, $this->variantOf('Mug')->id, $mugs, self::ZONE_A);
        }
    }

    private function delivery(): array
    {
        return ['lat' => 12.97, 'lng' => 77.59];
    }

    private function quote(): array
    {
        return app(EcommerceCheckoutQuoteService::class)->build($this->user, $this->delivery(), self::ZONE_A);
    }

    private function input(array $quote, array $over = []): array
    {
        return $over + [
            'client_token' => 'tok-'.bin2hex(random_bytes(6)),
            'quote_token' => $quote['quote_token'],
            'payment_method' => 'cod',
            'address' => '12 MG Road',
            'lat' => 12.97,
            'lng' => 77.59,
        ];
    }

    private function place(array $input): array
    {
        return app(EcommerceCheckoutService::class)->place($this->user, $input, self::ZONE_A);
    }

    private function thrown(callable $fn): \Throwable
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            return $e;
        }
        $this->fail('Expected an exception.');
    }

    private function fund(float $amount): void
    {
        DB::table('user_wallet')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->user->id, 'amount_balance' => $amount, 'amount_added' => $amount, 'amount_spent' => 0]);
    }

    // ------------------------------------------------------------------ quote

    public function test_quote_prices_each_seller_separately(): void
    {
        $this->fill(2, 1);   // seller one: 200 (below the 500 free threshold), seller two: 50
        $q = $this->quote();

        [$g1, $g2] = $q['groups'];
        $this->assertSame(200.0, $g1['items_total']);
        $this->assertSame(40.0, $g1['shipping_fee']);
        $this->assertFalse($g1['free_shipping_applied']);
        $this->assertSame(5.0, $g1['handling_fee']);
        $this->assertSame(245.0, $g1['total']);
        $this->assertSame(20.0, $g1['commission_amount'], '10% of 200');
        $this->assertSame(185.0, $g1['seller_net'], 'items + handling - commission');

        $this->assertSame(50.0, $g2['items_total']);
        $this->assertSame(90.0, $g2['total']);

        $this->assertSame(335.0, $q['totals']['grand_total']);
        $this->assertSame(80.0, $q['totals']['shipping_total']);
        $this->assertTrue($q['placeable']);
    }

    public function test_free_shipping_is_absorbed_by_the_seller(): void
    {
        $this->fill(5, 0);   // 500 reaches the threshold
        $g = $this->quote()['groups'][0];

        $this->assertTrue($g['free_shipping_applied']);
        $this->assertSame(0.0, $g['shipping_fee']);
        $this->assertSame(40.0, $g['shipping_cost'], 'real delivery cost is kept');
        $this->assertSame(505.0, $g['total']);
        $this->assertSame(500 + 5 - 50 - 40.0, $g['seller_net']);
    }

    public function test_tax_is_added_to_items_only(): void
    {
        Setting::query()->updateOrCreate(['name' => 'service_tax_for_ecommerce'], ['value' => '10']);
        $this->fill(2, 0);
        $g = $this->quote()['groups'][0];

        $this->assertSame(20.0, $g['tax_total']);
        $this->assertSame(200 + 20 + 40 + 5.0, $g['total']);
    }

    public function test_quote_token_changes_when_anything_the_customer_agreed_to_changes(): void
    {
        $this->fill(2, 1);
        $a = $this->quote()['quote_token'];
        $this->assertSame($a, $this->quote()['quote_token'], 'stable for the same cart');

        $this->variantOf('Tee')->update(['price' => 101]);
        $this->assertNotSame($a, $this->quote()['quote_token']);
    }

    public function test_an_unpriceable_seller_blocks_placement(): void
    {
        $this->fakeShipping([11 => null]);
        $this->fill(1, 1);
        $q = $this->quote();

        $this->assertFalse($q['placeable']);
        $this->assertSame('shipping_unavailable', $q['groups'][1]['shipping_error']['code']);

        $e = $this->thrown(fn () => $this->place($this->input($q)));
        $this->assertInstanceOf(EcommerceCheckoutException::class, $e);
        $this->assertSame('shipping_unavailable', $e->errorCode);
        $this->assertSame(0, EcommerceOrder::query()->count());
    }

    public function test_empty_cart_and_cart_with_issues_cannot_be_quoted(): void
    {
        $this->assertSame('cart_empty', $this->thrown(fn () => $this->quote())->errorCode);

        $this->fill(1, 1);
        $this->variantOf('Mug')->update(['stock_qty' => 0]);
        $e = $this->thrown(fn () => $this->quote());
        $this->assertSame('cart_has_issues', $e->errorCode);
        $this->assertSame('out_of_stock', $e->issues[0]['code']);
    }

    public function test_without_the_courier_module_the_real_quoter_reports_shipping_unavailable(): void
    {
        $e = $this->thrown(fn () => (new EcommerceShippingQuoter)->quote(['lat' => 10, 'lng' => 77], ['lat' => 12, 'lng' => 77], [], self::ZONE_A));
        $this->assertInstanceOf(EcommerceShippingException::class, $e);
        $this->assertSame('shipping_unavailable', $e->errorCode);
    }

    // ---------------------------------------------------------------- placing

    public function test_placing_creates_the_order_reserves_stock_and_empties_the_cart(): void
    {
        $this->fill(2, 1);
        $q = $this->quote();
        $r = $this->place($this->input($q));

        $order = $r['order'];
        $this->assertFalse($r['replayed']);
        $this->assertSame(335.0, $order->grand_total);
        $this->assertSame('cod', $order->payment_method);
        $this->assertFalse($order->is_paid);
        $this->assertCount(2, $order->subOrders);

        $sub = $order->subOrders[0];
        $this->assertSame('placed', $sub->status->value);
        $this->assertNotNull($sub->seller_confirm_by);
        $this->assertSame(4, strlen($sub->delivery_code));
        $this->assertSame(40.0, $sub->shipping_cost);
        $this->assertSame(185.0, $sub->seller_net);
        $this->assertSame('Tee', $sub->items[0]->product_name);
        $this->assertSame(10.0, $sub->items[0]->commission_percent);
        $this->assertSame(7, $sub->courier_size_tier_id);

        $this->assertSame(2, $this->variantOf('Tee')->fresh()->reserved_qty);
        $this->assertSame(1, $this->variantOf('Mug')->fresh()->reserved_qty);
        $this->assertSame(0, $this->cart->summary($this->user, self::ZONE_A)['line_count']);
        $this->assertSame(2, DB::table('ecommerce_order_events')->where('type', 'placed')->count());
    }

    public function test_auto_accept_sellers_start_confirmed(): void
    {
        $this->s2->update(['auto_accept_orders' => true]);
        $this->fill(1, 1);
        $order = $this->place($this->input($this->quote()))['order'];

        $this->assertSame('placed', $order->subOrders[0]->status->value);
        $this->assertSame('seller_confirmed', $order->subOrders[1]->status->value);
        $this->assertNull($order->subOrders[1]->seller_confirm_by);
    }

    public function test_wallet_payment_charges_once_and_marks_paid(): void
    {
        $this->fund(1000);
        $this->fill(2, 1);
        $order = $this->place($this->input($this->quote(), ['payment_method' => 'wallet']))['order'];

        $this->assertTrue($order->is_paid);
        $wallet = DB::table('user_wallet')->first();
        $this->assertEquals(665.0, (float) $wallet->amount_balance);
        $this->assertEquals(335.0, (float) $wallet->amount_spent);
        $this->assertSame(1, DB::table('user_wallet_history')->where('transaction_id', $order->id)->count());
    }

    public function test_insufficient_wallet_rolls_everything_back(): void
    {
        $this->fund(100);
        $this->fill(2, 1);
        $q = $this->quote();

        $this->thrown(fn () => $this->place($this->input($q, ['payment_method' => 'wallet'])));

        $this->assertSame(0, EcommerceOrder::query()->count());
        $this->assertSame(0, $this->variantOf('Tee')->fresh()->reserved_qty, 'reservation undone');
        $this->assertSame(2, $this->cart->summary($this->user, self::ZONE_A)['line_count'] === 2 ? 2 : 0, 'cart kept');
        $this->assertEquals(100.0, (float) DB::table('user_wallet')->value('amount_balance'));
        $this->assertSame(0, DB::table('user_wallet_history')->count());
    }

    public function test_repeating_the_same_client_token_returns_the_same_order(): void
    {
        $this->fund(1000);
        $this->fill(2, 1);
        $input = $this->input($this->quote(), ['payment_method' => 'wallet']);

        $first = $this->place($input);
        $again = $this->place($input);

        $this->assertTrue($again['replayed']);
        $this->assertSame($first['order']->id, $again['order']->id);
        $this->assertSame(1, EcommerceOrder::query()->count());
        $this->assertSame(2, $this->variantOf('Tee')->fresh()->reserved_qty, 'reserved once');
        $this->assertEquals(665.0, (float) DB::table('user_wallet')->value('amount_balance'), 'charged once');
    }

    public function test_a_changed_price_returns_409_with_the_fresh_quote_and_places_nothing(): void
    {
        $this->fill(2, 1);
        $q = $this->quote();
        $this->variantOf('Tee')->update(['price' => 120]);

        $e = $this->thrown(fn () => $this->place($this->input($q)));
        $this->assertSame('quote_changed', $e->errorCode);
        $this->assertSame(409, $e->httpStatus);
        $this->assertSame(240.0, $e->quote['groups'][0]['items_total']);
        $this->assertSame(0, EcommerceOrder::query()->count());
    }

    public function test_stock_taken_between_quote_and_place_is_refused(): void
    {
        $this->fill(2, 1);
        $q = $this->quote();
        // Another shopper reserved most of the stock after this customer's quote: available drops below 2.
        $this->variantOf('Tee')->update(['reserved_qty' => 9]);

        $e = $this->thrown(fn () => $this->place($this->input($q)));
        $this->assertContains($e->errorCode, ['cart_has_issues', 'insufficient_stock']);
        $this->assertSame(0, EcommerceOrder::query()->count());
        $this->assertSame(0, $this->variantOf('Mug')->fresh()->reserved_qty, 'all-or-nothing across sellers');
    }

    // -------------------------------------------------------------------- API

    public function test_checkout_api_round_trip(): void
    {
        $this->fill(2, 1);
        $this->getJson('/api/v1/ecommerce/checkout/quote', self::A)->assertUnauthorized();

        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/ecommerce/checkout/quote')->assertStatus(422);   // no location

        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', self::A)->assertOk()
            ->assertJsonPath('data.totals.grand_total', 335)->json('data');
        $this->assertArrayNotHasKey('_lines', $quote['groups'][0]);

        $body = ['client_token' => 'api-token-1', 'quote_token' => $quote['quote_token'], 'payment_method' => 'cod', 'address' => '12 MG Road'];
        $placed = $this->postJson('/api/v1/ecommerce/checkout', $body, self::A)->assertCreated()
            ->assertJsonPath('data.grand_total', 335)->assertJsonCount(2, 'data.sub_orders')->json();
        $this->assertFalse($placed['meta']['replayed']);

        $this->postJson('/api/v1/ecommerce/checkout', $body, self::A)->assertOk()
            ->assertJsonPath('meta.replayed', true)->assertJsonPath('data.id', $placed['data']['id']);

        $this->postJson('/api/v1/ecommerce/checkout', ['payment_method' => 'card'] + $body, self::A)->assertStatus(422);

        $dir = getenv('ECOMMERCE_DUMP_FIXTURES');
        if ($dir) {
            @mkdir($dir, 0777, true);
            file_put_contents(rtrim($dir, '/').'/customer_checkout_quote.json', json_encode(['success' => true, 'data' => $quote], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            file_put_contents(rtrim($dir, '/').'/customer_order_placed.json', json_encode($placed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
    }

    public function test_api_returns_409_with_a_fresh_quote_when_prices_moved(): void
    {
        $this->fill(1, 0);
        Sanctum::actingAs($this->user);
        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', self::A)->json('data');
        $this->variantOf('Tee')->update(['price' => 150]);

        $this->postJson('/api/v1/ecommerce/checkout', ['client_token' => 'api-token-2', 'quote_token' => $quote['quote_token'], 'payment_method' => 'cod', 'address' => 'x'], self::A)
            ->assertStatus(409)->assertJsonPath('error_code', 'quote_changed')->assertJsonPath('quote.groups.0.items_total', 150);
    }
}
