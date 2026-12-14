<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ecommerce\Http\Controllers\UserWeb\BuyPageController;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceProductVariant;

/**
 * Phase 3 of the marketplace customer website (buy): the cart, checkout, payment and order-placed shells; the private
 * (noindex) head; the gateway's success redirect landing on the web order; and the whole buying journey the pages make,
 * driven over the browser's web session alone (no bearer token): location, add to cart, quote, place, stale quote.
 */
class UserWebBuyTest extends EcommerceTestCase
{
    private $seller;

    private $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->fakeZones();
        $this->fakeShipping();
        Cache::flush();
        Schema::table('users', fn ($t) => $t->string('profile_picture')->default('https://example.test/p.png'));
        Schema::table('users', fn ($t) => $t->string('gender')->nullable());
        if (Schema::hasTable('admin_details') && ! Schema::hasColumn('admin_details', 'user_id')) {
            Schema::table('admin_details', fn ($t) => $t->unsignedInteger('user_id')->nullable());
        }
        $this->app->instance(\App\Services\Landing\LandingModuleCatalog::class, new class extends \App\Services\Landing\LandingModuleCatalog
        {
            public function forLocale(?string $locale): array
            {
                return [];
            }
        });
        Schema::create('countries', function ($t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->string('code')->nullable();
            $t->string('dial_code')->nullable();
            $t->string('flag')->nullable();
            $t->boolean('active')->default(true);
            $t->string('currency_code')->nullable();
            $t->string('currency_symbol')->nullable();
            $t->timestamps();
        });
        Schema::create('third_party_settings', function ($t) {
            $t->increments('id');
            $t->string('module')->nullable();
            $t->string('name')->nullable();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Setting::query()->updateOrCreate(['name' => 'app_name'], ['value' => 'Remart']);
        $this->switches(1, 1);
        $this->seller = $this->makeSeller('Shop', self::ZONE_A, ['latitude' => 12.9, 'longitude' => 77.5]);
        $this->category = $this->makeCategory('Fashion');
    }

    private function switches(int $addon, int $web): void
    {
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => (string) $addon]);
        Setting::query()->updateOrCreate(['name' => 'ecommerce-user-web-addon'], ['value' => (string) $web]);
        Cache::flush();
    }

    private function inertia(string $url)
    {
        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
    }

    private function customer(): User
    {
        return User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara', 'mobile' => '9990001']));
    }

    private function seoHead(\Inertia\Response $response): string
    {
        $seo = (new \ReflectionProperty($response, 'viewData'))->getValue($response)['pageSeo'];

        return view('partials.page-seo', ['pageSeo' => $seo])->render();
    }

    public function test_the_buy_pages_follow_the_web_switch(): void
    {
        $order = '9d3c1b5e-7d44-4e0b-8a52-0f3b1c2d4e5f';
        $this->switches(1, 0);
        foreach (['/ecommerce/cart', '/ecommerce/checkout', "/ecommerce/orders/{$order}/pay", "/ecommerce/orders/{$order}/placed"] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->switches(1, 1);
        foreach (['/ecommerce/cart', '/ecommerce/checkout', "/ecommerce/orders/{$order}/pay", "/ecommerce/orders/{$order}/placed"] as $url) {
            $this->inertia($url)->assertOk();
        }
    }

    public function test_each_shell_names_its_page_and_passes_the_order_id(): void
    {
        $order = '9d3c1b5e-7d44-4e0b-8a52-0f3b1c2d4e5f';
        $this->assertSame('ecommerce/user-web/cart/index', $this->inertia('/ecommerce/cart')->json('component'));
        $this->assertSame('ecommerce/user-web/checkout/index', $this->inertia('/ecommerce/checkout')->json('component'));
        $pay = $this->inertia("/ecommerce/orders/{$order}/pay");
        $this->assertSame('ecommerce/user-web/orders/pay', $pay->json('component'));
        $this->assertSame($order, $pay->json('props.orderId'));
        $this->assertSame('ecommerce/user-web/orders/placed', $this->inertia("/ecommerce/orders/{$order}/placed")->json('component'));
    }

    public function test_an_order_id_that_is_not_a_uuid_is_a_404(): void
    {
        // Matched against the route table (rendering the 404 page itself needs core tables this test schema lacks):
        // the app-wide fallback takes these, never the order pages.
        foreach (['/ecommerce/orders/12/pay', '/ecommerce/orders/not-an-id/placed'] as $url) {
            $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($url));
            $this->assertStringNotContainsString('ecommerce.user-web', (string) $route->getName(), $url);
        }
    }

    public function test_every_buy_page_is_kept_out_of_search_results(): void
    {
        $controller = app(BuyPageController::class);
        foreach ([$controller->cart(), $controller->checkout(), $controller->pay('x'), $controller->placed('x')] as $response) {
            $this->assertStringContainsString('noindex', $this->seoHead($response));
        }
    }

    public function test_checkout_gets_the_wallet_balance_and_contact_only_for_a_signed_in_customer(): void
    {
        $guest = $this->inertia('/ecommerce/checkout')->assertOk();
        $this->assertNull($guest->json('props.walletBalance'));
        $this->assertNull($guest->json('props.profile'));

        $user = $this->customer();
        DB::table('user_wallet')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $user->id, 'amount_balance' => 250.5]);
        $this->actingAs($user);

        $res = $this->inertia('/ecommerce/checkout')->assertOk();
        $this->assertEquals(250.5, $res->json('props.walletBalance'));
        $this->assertSame(['name' => 'Cara', 'phone' => '9990001'], $res->json('props.profile'));
    }

    public function test_the_gateways_success_redirect_lands_on_the_web_order_page(): void
    {
        $order = '9d3c1b5e-7d44-4e0b-8a52-0f3b1c2d4e5f';
        $payment = (object) ['payment_for' => 'ecommerce', 'ecommerce_order_id' => $order];
        $method = new \ReflectionMethod(\App\Http\Controllers\PaymentGatewayController::class, 'ecommercePaymentSuccessRedirect');

        $redirect = $method->invoke(app(\App\Http\Controllers\PaymentGatewayController::class), $payment);

        $this->assertSame(url("/ecommerce/orders/{$order}/placed"), $redirect->getTargetUrl());
        // Another module's payment is not claimed by this redirect.
        $this->assertNull($method->invoke(app(\App\Http\Controllers\PaymentGatewayController::class), (object) ['payment_for' => 'food', 'ecommerce_order_id' => null]));
    }

    public function test_the_whole_buying_journey_works_on_the_web_session(): void
    {
        $this->liveProduct($this->seller, $this->category->id, 'Tee', 100, ['M' => 10]);
        $variant = EcommerceProductVariant::query()->firstOrFail();
        $this->actingAs($this->customer());
        $h = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];

        // The page's location step, then add to cart, then the cart the page draws.
        $this->postJson('/api/v1/ecommerce/location', ['lat' => 12.97, 'lng' => 77.59, 'address' => 'MG Road'])->assertCreated();
        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variant->id, 'quantity' => 2], $h)->assertCreated()->assertJsonPath('data.item_count', 2);
        $cart = $this->getJson('/api/v1/ecommerce/cart', $h)->assertOk();
        $cart->assertJsonPath('data.checkout_ready', true);
        $cart->assertJsonStructure(['data' => ['groups' => [['seller' => ['id', 'name'], 'items' => [['id', 'status', 'line_total']]]], 'savings' => ['mrp_total', 'discount_total'], 'free_delivery']]);
        $this->getJson('/api/v1/ecommerce/cart/offers', $h)->assertOk()->assertJsonStructure(['data' => ['offers', 'applied']]);

        // Checkout: the quote, the gateways list, and the promo list the page loads together.
        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', $h)->assertOk();
        $quote->assertJsonPath('data.placeable', true);
        $quote->assertJsonStructure(['data' => ['groups', 'totals' => ['grand_total'], 'cod' => ['available'], 'promo', 'quote_token']]);
        $token = $quote->json('data.quote_token');

        // A quote the customer did not see is refused with the code and fresh quote the page needs to show "Prices changed".
        $variant->update(['price' => 130]);
        $this->postJson('/api/v1/ecommerce/checkout', ['client_token' => 'web-token-1', 'quote_token' => $token, 'payment_method' => 'cod', 'address' => 'MG Road', 'contact_phone' => '9990001'], $h)
            ->assertStatus(409)->assertJsonPath('error_code', 'quote_changed')->assertJsonPath('quote.groups.0.items_total', 260);
        $this->assertSame(0, EcommerceOrder::query()->count());

        // Seeing the new quote and placing it works, and a repeat of the same request returns the same order (idempotent).
        $fresh = $this->getJson('/api/v1/ecommerce/checkout/quote', $h)->json('data.quote_token');
        $body = ['client_token' => 'web-token-2', 'quote_token' => $fresh, 'payment_method' => 'cod', 'address' => 'MG Road', 'contact_name' => 'Cara', 'contact_phone' => '9990001'];
        $placed = $this->postJson('/api/v1/ecommerce/checkout', $body, $h)->assertCreated();
        $placed->assertJsonPath('data.payment_due', false)->assertJsonPath('data.payment_method', 'cod');
        $this->postJson('/api/v1/ecommerce/checkout', $body, $h)->assertOk()->assertJsonPath('data.id', $placed->json('data.id'));
        $this->assertSame(1, EcommerceOrder::query()->count());

        // The placed page reads the order, and the cart badge is back to zero.
        $this->getJson('/api/v1/ecommerce/orders/'.$placed->json('data.id'), $h)->assertOk()->assertJsonPath('data.is_paid', false);
        $this->getJson('/api/v1/ecommerce/cart', $h)->assertJsonPath('data.item_count', 0);
    }

    public function test_an_empty_cart_is_refused_by_the_quote_with_a_code_the_page_can_show(): void
    {
        $this->actingAs($this->customer());
        $this->getJson('/api/v1/ecommerce/checkout/quote', ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'])
            ->assertStatus(422)->assertJsonPath('error_code', 'cart_empty');
    }
}
