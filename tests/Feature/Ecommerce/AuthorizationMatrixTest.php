<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceStoreOwner;

/**
 * Who may call what, checked from the route list so a new route cannot quietly ship unprotected:
 *   - every customer route that is not public browsing needs a signed-in customer; every seller route except login does;
 *   - every admin route needs dashboard access and every admin action that changes money or orders needs its own permission;
 *   - another customer / another seller / a customer on seller routes / a seller on admin routes get a refusal, never data;
 *   - the three admin roles (view, support, finance) can do exactly their share.
 */
class AuthorizationMatrixTest extends EcommerceReturnTestCase
{
    /** Customer endpoints that are public browsing by design. */
    private const PUBLIC_CUSTOMER = ['status', 'location.store', 'location.show', 'home', 'filters', 'products.suggest', 'products.index', 'sellers.show', 'products.show', 'products.delivery', 'products.related', 'products.reviews', 'products.questions'];

    private const OPEN_SELLER = ['login', 'forgot-password'];

    /** @return list<Route> */
    private function routes(string $prefix): array
    {
        return collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => str_starts_with((string) $r->getName(), $prefix))
            ->values()->all();
    }

    private function customerRoutes(): array
    {
        return array_values(array_filter($this->routes('ecommerce.api.'), fn (Route $r) => ! str_starts_with((string) $r->getName(), 'ecommerce.api.store.')));
    }

    private function sellerRoutes(): array
    {
        return $this->routes('ecommerce.api.store.');
    }

    private function adminRoutes(): array
    {
        return $this->routes('ecommerce.admin.');
    }

    private function short(Route $r, string $prefix): string
    {
        return substr((string) $r->getName(), strlen($prefix));
    }

    /** A request path for [$route] with its parameters filled with [$id]. */
    private function path(Route $r, string|int $id = 1): string
    {
        return '/'.preg_replace_callback('/\{([^}?]+)\??\}/', function (array $m) use ($r, $id) {
            // Order ids are UUIDs, every other id is a number.
            return str_contains((string) ($r->wheres[$m[1]] ?? ''), '8}') ? '00000000-0000-0000-0000-000000000000' : (string) $id;
        }, $r->uri());
    }

    private function hit(Route $r, string|int $id = 1)
    {
        $method = strtolower($r->methods()[0]);

        return $this->json($method === 'get' ? 'GET' : strtoupper($method), $this->path($r, $id), []);
    }

    // ------------------------------------------------------------------ static: the guards are in place

    public function test_every_route_sits_behind_the_right_guard(): void
    {
        $this->assertGreaterThan(25, count($this->customerRoutes()));
        $this->assertGreaterThan(30, count($this->sellerRoutes()));
        $this->assertGreaterThan(20, count($this->adminRoutes()));

        foreach ($this->customerRoutes() as $r) {
            if (in_array($this->short($r, 'ecommerce.api.'), self::PUBLIC_CUSTOMER, true)) {
                continue;
            }
            $this->assertContains('auth:sanctum', $r->gatherMiddleware(), $r->getName().' must need a signed-in customer');
        }
        foreach ($this->sellerRoutes() as $r) {
            if (in_array($this->short($r, 'ecommerce.api.store.'), self::OPEN_SELLER, true)) {
                $this->assertContains('throttle:ecommerce-login', $r->gatherMiddleware(), $r->getName().' must be rate limited');

                continue;
            }
            $this->assertContains('auth:sanctum', $r->gatherMiddleware(), $r->getName().' must need a signed-in seller');
        }
        foreach ($this->adminRoutes() as $r) {
            $middleware = $r->gatherMiddleware();
            $this->assertContains('ecommerce_admin', $middleware, $r->getName().' must need admin access');
            if (in_array('POST', $r->methods(), true) || in_array('PUT', $r->methods(), true) || in_array('DELETE', $r->methods(), true)) {
                $isMoney = preg_match('/payouts|returns\.(decide|retry)|orders\.(retry|cancel)|refund-requests\.(approve|decline)/', (string) $r->getName());
                if ($isMoney) {
                    $this->assertTrue(
                        collect($middleware)->contains(fn ($m) => str_starts_with((string) $m, 'ecommerce_permission:')),
                        $r->getName().' changes money or orders and needs its own permission'
                    );
                }
            }
        }
    }

    // ------------------------------------------------------------------ anonymous

    public function test_anonymous_callers_are_refused_on_every_protected_route(): void
    {
        foreach ($this->customerRoutes() as $r) {
            if (in_array($this->short($r, 'ecommerce.api.'), self::PUBLIC_CUSTOMER, true)) {
                continue;
            }
            $this->assertSame(401, $this->hit($r)->status(), $r->getName());
        }
        foreach ($this->sellerRoutes() as $r) {
            if (in_array($this->short($r, 'ecommerce.api.store.'), self::OPEN_SELLER, true)) {
                continue;
            }
            $this->assertSame(401, $this->hit($r)->status(), $r->getName());
        }
        foreach ($this->adminRoutes() as $r) {
            $this->assertContains($this->hit($r)->status(), [401, 403, 302], $r->getName());
        }
    }

    // ------------------------------------------------------------------ cross-tenant: customers

    public function test_another_customer_gets_nothing_from_someones_order_or_return(): void
    {
        $sub = $this->delivered();
        $return = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'defective', null, ['p.jpg'])['return'];
        $eve = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve', 'mobile' => '66']));
        Sanctum::actingAs($eve);

        $orderId = $sub->ecommerce_order_id;
        $this->getJson("/api/v1/ecommerce/orders/{$orderId}")->assertNotFound();
        $this->postJson("/api/v1/ecommerce/orders/{$orderId}/cancel-unpaid")->assertNotFound();
        $this->postJson("/api/v1/ecommerce/orders/{$orderId}/sub-orders/{$sub->id}/cancel")->assertNotFound();
        $this->getJson("/api/v1/ecommerce/sub-orders/{$sub->id}/return-options")->assertNotFound();
        $this->postJson("/api/v1/ecommerce/sub-orders/{$sub->id}/returns/quote", ['reason' => 'defective', 'items' => $this->lines(1)])->assertNotFound();
        $this->postJson("/api/v1/ecommerce/sub-orders/{$sub->id}/returns", ['reason' => 'changed_mind', 'items' => $this->lines(1)])->assertNotFound();
        $this->getJson("/api/v1/ecommerce/returns/{$return->id}")->assertNotFound();
        $this->postJson("/api/v1/ecommerce/returns/{$return->id}/cancel")->assertNotFound();
        $this->postJson("/api/v1/ecommerce/returns/{$return->id}/appeal", [])->assertNotFound();

        $this->getJson('/api/v1/ecommerce/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/ecommerce/returns')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame('defective', $return->fresh()->reason_code);
        $this->assertSame('approved', $return->fresh()->status->value, 'nothing changed');
    }

    // ------------------------------------------------------------------ cross-tenant: sellers

    public function test_another_seller_gets_nothing_from_a_sellers_orders_returns_or_products(): void
    {
        $sub = $this->delivered();
        $return = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        $productId = $this->variant()->ecommerce_product_id;

        $other = $this->makeSeller('Rival', self::ZONE_A);
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $other->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($other->user_id));
        $base = '/api/v1/ecommerce/store';

        $this->getJson("$base/orders/{$sub->id}")->assertNotFound();
        foreach (['confirm', 'pack'] as $action) {
            $this->postJson("$base/orders/{$sub->id}/$action")->assertNotFound();
        }
        $this->postJson("$base/orders/{$sub->id}/reject", ['reason' => 'nope nope'])->assertNotFound();

        $this->getJson("$base/returns/{$return->id}")->assertNotFound();
        $this->postJson("$base/returns/{$return->id}/approve")->assertNotFound();
        $this->postJson("$base/returns/{$return->id}/reject", ['reason' => 'nope nope'])->assertNotFound();
        $this->postJson("$base/returns/{$return->id}/accept", ['resellable' => true])->assertNotFound();
        $this->postJson("$base/returns/{$return->id}/problem", ['note' => 'nope nope'])->assertNotFound();

        $this->getJson("$base/catalog/products/{$productId}")->assertNotFound();
        $this->putJson("$base/catalog/products/{$productId}", ['name' => 'Hijacked'])->assertStatus(404);
        $this->postJson("$base/catalog/products/{$productId}/status", ['status' => 'hidden'])->assertNotFound();

        $this->getJson("$base/orders?tab=history")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("$base/returns?tab=action")->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame('requested', $return->fresh()->status->value);
        $this->assertSame('active', DB::table('ecommerce_products')->where('id', $productId)->value('status'));
    }

    public function test_a_customer_cannot_use_seller_routes(): void
    {
        $sub = $this->delivered();
        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/ecommerce/store/orders')->assertForbidden();
        $this->postJson("/api/v1/ecommerce/store/orders/{$sub->id}/confirm")->assertForbidden();
        $this->getJson('/api/v1/ecommerce/store/returns')->assertForbidden();
        $this->getJson('/api/v1/ecommerce/store/earnings')->assertForbidden();
        $this->getJson('/api/v1/ecommerce/store/catalog/products')->assertForbidden();
    }

    // ------------------------------------------------------------------ admin

    /** Replace the permission checker with one that grants exactly [$slugs]. */
    private function adminWith(array $slugs): void
    {
        $this->app->instance('access', new class($slugs)
        {
            public function __construct(private array $slugs)
            {
            }

            public function hasPermissions(array $permissions, $requireAll = false): bool
            {
                $has = array_intersect($permissions, $this->slugs);

                return $requireAll ? count($has) === count($permissions) : $has !== [];
            }

            public function __call($name, $arguments)
            {
                return false;
            }
        });
        $admin = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Staff']));
        Sanctum::actingAs($admin);
    }

    public function test_someone_without_dashboard_access_cannot_open_or_use_any_admin_route(): void
    {
        $this->adminWith([]);
        foreach ($this->adminRoutes() as $r) {
            $this->assertSame(403, $this->hit($r)->status(), $r->getName());
        }
    }

    public function test_a_view_only_admin_reads_everything_and_changes_nothing(): void
    {
        $sub = $this->packed('wallet', 2);
        $this->adminWith(['access-dashboard']);

        foreach (['/ecommerce/admin/orders/list', '/ecommerce/admin/returns/list', '/ecommerce/admin/payouts/list', '/ecommerce/admin/payouts/balances', '/ecommerce/admin/refund-requests/list'] as $url) {
            $this->getJson($url)->assertOk();
        }
        $this->postJson("/ecommerce/admin/orders/{$sub->id}/cancel", ['reason' => 'because'])->assertForbidden();
        $this->postJson("/ecommerce/admin/orders/{$sub->id}/retry-courier")->assertForbidden();
        $this->postJson('/ecommerce/admin/returns/1/decide', ['decision' => 'approve', 'note' => 'okay'])->assertForbidden();
        $this->postJson('/ecommerce/admin/payouts/build')->assertForbidden();
        $this->postJson('/ecommerce/admin/payouts/1/paid', ['reference' => 'x'])->assertForbidden();
        $this->postJson("/ecommerce/admin/payouts/sellers/{$this->seller->id}/adjust", ['amount' => 5, 'note' => 'abc', 'key' => 'k'])->assertForbidden();
        $this->postJson('/ecommerce/admin/refund-requests/1/approve', ['psp_reference' => 'x'])->assertForbidden();
        $this->assertSame('awaiting_courier', $sub->fresh()->status->value, 'nothing happened');
        $this->assertSame(0, DB::table('ecommerce_admin_actions')->count());
    }

    public function test_the_support_role_handles_orders_and_returns_but_not_money_out(): void
    {
        $sub = $this->packed('wallet', 2);
        $this->adminWith(['access-dashboard', 'ecommerce-support']);

        $this->postJson("/ecommerce/admin/orders/{$sub->id}/cancel", ['reason' => 'Seller closed'])->assertOk();
        $this->postJson('/ecommerce/admin/returns/99/decide', ['decision' => 'approve', 'note' => 'okay'])->assertNotFound()->assertJsonPath('message', 'Return not found.');
        $this->postJson('/ecommerce/admin/payouts/build')->assertForbidden();
        $this->postJson("/ecommerce/admin/payouts/sellers/{$this->seller->id}/withhold", ['reason' => 'whatever'])->assertForbidden();
        $this->postJson('/ecommerce/admin/refund-requests/1/decline', [])->assertForbidden();
    }

    public function test_the_finance_role_handles_payouts_and_refunds_but_not_orders(): void
    {
        $sub = $this->packed('wallet', 2);
        $this->adminWith(['access-dashboard', 'ecommerce-finance']);

        $this->postJson('/ecommerce/admin/payouts/build')->assertOk();
        $this->postJson("/ecommerce/admin/payouts/sellers/{$this->seller->id}/withhold", ['reason' => 'Review'])->assertOk();
        $this->postJson("/ecommerce/admin/orders/{$sub->id}/cancel", ['reason' => 'because'])->assertForbidden();
        $this->postJson('/ecommerce/admin/returns/1/decide', ['decision' => 'approve', 'note' => 'okay'])->assertForbidden();
        $this->assertSame('awaiting_courier', $sub->fresh()->status->value);
    }

    public function test_demo_mode_blocks_every_admin_write(): void
    {
        $sub = $this->packed('wallet', 2);
        $this->adminWith(['access-dashboard', 'ecommerce-support', 'ecommerce-finance']);
        putenv('APP_FOR=demo');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'demo';

        try {
            $this->postJson("/ecommerce/admin/orders/{$sub->id}/cancel", ['reason' => 'because'])->assertForbidden();
            $this->postJson('/ecommerce/admin/payouts/build')->assertForbidden();
            $this->postJson('/ecommerce/admin/returns/1/decide', ['decision' => 'approve', 'note' => 'okay'])->assertForbidden();
            $this->postJson('/ecommerce/admin/refund-requests/1/approve', ['psp_reference' => 'x'])->assertForbidden();
            $this->assertSame('awaiting_courier', $sub->fresh()->status->value);
        } finally {
            putenv('APP_FOR');
            unset($_ENV['APP_FOR'], $_SERVER['APP_FOR']);
        }
    }
}
