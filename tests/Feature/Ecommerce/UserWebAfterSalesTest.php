<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ecommerce\Http\Controllers\UserWeb\AfterSalesPageController;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceProductVariant;

/**
 * Phase 4 of the marketplace customer website (after-sales): the orders, order, tracking, returns and reviews shells (private,
 * so noindex, with ids constrained in the route), and the calls those pages make - list with filters, detail with payment and
 * timeline, tracking, cancel quote + cancel, buy again, return options, reviews - driven over the browser's web session.
 */
class UserWebAfterSalesTest extends EcommerceTestCase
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

    private function placeOrder(): array
    {
        $this->liveProduct($this->seller, $this->category->id, 'Tee', 100, ['M' => 10]);
        $variant = EcommerceProductVariant::query()->firstOrFail();
        $this->actingAs($this->customer());
        $h = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];
        $this->postJson('/api/v1/ecommerce/location', ['lat' => 12.97, 'lng' => 77.59, 'address' => 'MG Road'])->assertCreated();
        $this->postJson('/api/v1/ecommerce/cart/items', ['variant_id' => $variant->id, 'quantity' => 2], $h)->assertCreated();
        $token = $this->getJson('/api/v1/ecommerce/checkout/quote', $h)->json('data.quote_token');
        $order = $this->postJson('/api/v1/ecommerce/checkout', ['client_token' => 'as-token-1', 'quote_token' => $token, 'payment_method' => 'cod', 'address' => 'MG Road', 'contact_phone' => '9990001'], $h)->assertCreated()->json('data');

        return [$order, $h];
    }

    public function test_the_after_sales_pages_follow_the_web_switch_and_name_their_components(): void
    {
        $o = '9d3c1b5e-7d44-4e0b-8a52-0f3b1c2d4e5f';
        $pages = [
            '/ecommerce/orders' => 'orders/index',
            "/ecommerce/orders/{$o}" => 'orders/show',
            "/ecommerce/orders/{$o}/packages/7/track" => 'orders/track',
            '/ecommerce/packages/7/returns/new' => 'returns/new',
            '/ecommerce/returns' => 'returns/index',
            '/ecommerce/returns/5' => 'returns/show',
            '/ecommerce/reviews' => 'reviews/index',
            '/ecommerce/reviews/new/9' => 'reviews/write',
        ];
        $this->switches(1, 0);
        foreach (array_keys($pages) as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->switches(1, 1);
        foreach ($pages as $url => $component) {
            $this->assertSame("ecommerce/user-web/{$component}", $this->inertia($url)->assertOk()->json('component'), $url);
        }
    }

    public function test_ids_reach_the_page_and_are_constrained_in_the_route(): void
    {
        $o = '9d3c1b5e-7d44-4e0b-8a52-0f3b1c2d4e5f';
        $track = $this->inertia("/ecommerce/orders/{$o}/packages/7/track");
        $this->assertSame($o, $track->json('props.orderId'));
        $this->assertSame(7, $track->json('props.subOrderId'));
        $this->assertSame(5, $this->inertia('/ecommerce/returns/5')->json('props.returnId'));
        $this->assertSame(9, $this->inertia('/ecommerce/reviews/new/9')->json('props.itemId'));

        foreach (['/ecommerce/orders/12', '/ecommerce/returns/abc', "/ecommerce/orders/{$o}/packages/x/track", '/ecommerce/reviews/new/x'] as $url) {
            $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($url));
            $this->assertStringNotContainsString('ecommerce.user-web', (string) $route->getName(), $url);
        }
    }

    public function test_every_after_sales_page_is_kept_out_of_search_results(): void
    {
        $c = app(AfterSalesPageController::class);
        foreach ([$c->orders(), $c->order('x'), $c->track('x', 1), $c->returnRequest(1), $c->returns(), $c->returnDetail(1), $c->reviews(), $c->writeReview(1)] as $response) {
            $this->assertStringContainsString('noindex', $this->seoHead($response));
        }
    }

    public function test_the_orders_pages_read_the_list_detail_tracking_and_cancel_quote_over_the_web_session(): void
    {
        [$order, $h] = $this->placeOrder();
        $sub = $order['sub_orders'][0];

        // List, as the page asks for it: search + status[] + period[].
        $this->getJson('/api/v1/ecommerce/orders?status[]=on_the_way&period[]=last_30_days&q='.$order['order_no'], $h)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $order['id'])->assertJsonPath('data.0.sub_orders.0.items.0.name', 'Tee');
        $this->getJson('/api/v1/ecommerce/orders?status[]=delivered', $h)->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('meta.total_all', 1);

        // Detail: payment line and timeline are part of the single-order call.
        $this->getJson("/api/v1/ecommerce/orders/{$order['id']}", $h)->assertOk()
            ->assertJsonPath('data.payment.method', 'cod')->assertJsonStructure(['data' => ['timeline', 'sub_orders' => [['can_cancel', 'return', 'items']]]]);

        // Tracking has what the track page reads.
        $this->getJson("/api/v1/ecommerce/orders/{$order['id']}/sub-orders/{$sub['id']}/tracking", $h)->assertOk()
            ->assertJsonStructure(['data' => ['state', 'trackable', 'seller' => ['lat', 'lng'], 'destination' => ['address'], 'poll_seconds']]);

        // Another customer's order is a 404, never a leak.
        $this->actingAs(User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve'])));
        $this->getJson("/api/v1/ecommerce/orders/{$order['id']}", $h)->assertNotFound();
    }

    public function test_cancel_quote_then_cancel_then_buy_again_work_for_the_page(): void
    {
        [$order, $h] = $this->placeOrder();
        $sub = $order['sub_orders'][0];

        $this->getJson("/api/v1/ecommerce/orders/{$order['id']}/sub-orders/{$sub['id']}/cancel-quote", $h)->assertOk()
            ->assertJsonPath('data.can_cancel', true)->assertJsonStructure(['data' => ['fee', 'refund_amount', 'is_paid', 'warning_message']]);
        $cancelled = $this->postJson("/api/v1/ecommerce/orders/{$order['id']}/sub-orders/{$sub['id']}/cancel", ['reason' => 'Ordered by mistake'], $h)->assertOk();
        $this->assertSame('cancelled', $cancelled->json('data.sub_orders.0.status'));
        $this->getJson("/api/v1/ecommerce/orders/{$order['id']}/sub-orders/{$sub['id']}/cancel-quote", $h)->assertOk()->assertJsonPath('data.can_cancel', false);

        // Buy again puts the items back and says how many are in the cart.
        $this->postJson("/api/v1/ecommerce/orders/{$order['id']}/buy-again", [], $h)->assertOk()
            ->assertJsonPath('data.added.0.name', 'Tee (M)')->assertJsonPath('data.cart_item_count', 2);
        $this->getJson('/api/v1/ecommerce/orders?status[]=cancelled', $h)->assertJsonPath('meta.total', 1);
    }

    public function test_returns_and_reviews_start_empty_and_an_undelivered_package_offers_nothing(): void
    {
        [$order, $h] = $this->placeOrder();
        $sub = $order['sub_orders'][0];

        $options = $this->getJson("/api/v1/ecommerce/sub-orders/{$sub['id']}/return-options", $h)->assertOk();
        $this->assertFalse($options->json('data.items.0.returnable'));
        $this->assertNotEmpty($options->json('data.items.0.not_returnable_reason'));
        $this->assertContains('changed_mind', array_column($options->json('data.reasons'), 'code'));
        $this->getJson('/api/v1/ecommerce/returns', $h)->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/ecommerce/reviews/eligible', $h)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/ecommerce/reviews/mine', $h)->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v1/ecommerce/orders/{$order['id']}/invoice-link", $h)->assertStatus(409)->assertJsonPath('error_code', 'not_delivered');
    }
}
