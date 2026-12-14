<?php

namespace Tests\Feature\Courier;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Courier\Models\CourierOrder;

class CourierDispatcherProTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $this->seedPricing();
    }

    private function middlewareOf(string $routeName): array
    {
        return Route::getRoutes()->getByName($routeName)->gatherMiddleware();
    }

    // ---- who can reach what ----------------------------------------------------------------

    public function test_dispatcher_pro_routes_need_the_courier_permission_not_admin_dashboard_access(): void
    {
        foreach (['index', 'create', 'store', 'quote', 'view', 'eligible-drivers', 'assign-driver', 'cancel'] as $action) {
            $middleware = $this->middlewareOf("courier.pro.orders.$action");

            $this->assertContains('permission:dispatcher-courier', $middleware, "pro $action");
            $this->assertContains('courier_addon', $middleware, "pro $action");
            $this->assertNotContains('courier_admin', $middleware, "pro $action must not require admin access");
        }
    }

    public function test_admin_routes_still_require_admin_dashboard_access(): void
    {
        foreach (['courier.admin.orders.index', 'courier.admin.orders.store', 'courier.admin.pricing.index', 'courier.admin.settings'] as $name) {
            $this->assertContains('courier_admin', $this->middlewareOf($name), $name);
            $this->assertNotContains('permission:dispatcher-courier', $this->middlewareOf($name), $name);
        }
    }

    public function test_pricing_settings_and_dashboard_are_not_exposed_to_dispatcher_pro(): void
    {
        foreach (['courier.pro.pricing.index', 'courier.pro.settings', 'courier.pro.dashboard', 'courier.pro.pricing.rules.store'] as $name) {
            $this->assertFalse(Route::has($name), "$name must not exist");
        }
        // No Courier controller may serve these URLs under Dispatcher Pro. They fall through to the
        // app's generic fallback (its not-found handling), which is what an unknown URL gets.
        foreach (['/dispatcher-pro/courier/pricing', '/dispatcher-pro/courier/settings', '/dispatcher-pro/courier/dashboard'] as $url) {
            $route = Route::getRoutes()->match(\Illuminate\Http\Request::create($url, 'GET'));
            $this->assertStringNotContainsString('Courier', $route->getActionName(), $url);
            $this->assertTrue($route->isFallback, "$url should only reach the fallback route");
        }
    }

    public function test_both_portals_expose_the_same_order_endpoints(): void
    {
        $names = fn (string $prefix) => collect(Route::getRoutes()->getRoutesByName())
            ->keys()->filter(fn ($n) => str_starts_with($n, "$prefix.orders."))
            ->map(fn ($n) => substr($n, strlen("$prefix.orders.")))
            // Money actions (goods-cash payouts, manual refunds) are admin-only on purpose; see
            // CourierCodPayoutTest and CourierPartialRefundTest, which assert they are absent from Pro. Invoices show the
            // platform's and the driver's money, so they are admin-only too (CourierInvoiceTest).
            ->reject(fn ($n) => str_starts_with($n, 'payout.') || str_starts_with($n, 'refund.') || str_starts_with($n, 'return.') || $n === 'invoice')
            ->sort()->values()->all();

        $this->assertSame($names('courier.admin'), $names('courier.pro'));
        $this->assertGreaterThanOrEqual(12, count($names('courier.pro')));
    }

    // ---- the screens know which portal they are in -----------------------------------------

    public function test_pages_receive_the_portal_and_base_url_for_the_portal_they_are_served_from(): void
    {
        $this->withoutMiddleware();
        $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

        $pro = $this->withHeaders($inertia)->get('/dispatcher-pro/courier/orders')->assertOk();
        $this->assertSame('courier/admin/orders/index', $pro->json('component'));
        $this->assertSame('dispatcher-pro', $pro->json('props.portal'));
        $this->assertSame('/dispatcher-pro/courier', $pro->json('props.base'));

        $admin = $this->withHeaders($inertia)->get('/courier/admin/orders')->assertOk();
        $this->assertSame('admin', $admin->json('props.portal'));
        $this->assertSame('/courier/admin', $admin->json('props.base'));

        $create = $this->withHeaders($inertia)->get('/dispatcher-pro/courier/orders/create')->assertOk();
        $this->assertSame('dispatcher-pro', $create->json('props.portal'));
        $this->assertArrayHasKey('pod_defaults', $create->json('props'));

        $order = $this->createJob();
        $show = $this->withHeaders($inertia)->get("/dispatcher-pro/courier/orders/view/{$order->id}")->assertOk();
        $this->assertSame('/dispatcher-pro/courier', $show->json('props.base'));
        $this->assertSame($order->id, $show->json('props.order.id'));
    }

    public function test_a_dispatcher_can_run_the_whole_booking_flow_through_the_pro_endpoints(): void
    {
        $this->withoutMiddleware();
        $driver = $this->makeDriver(['name' => 'Asha', 'mobile' => '111']);
        $body = $this->jobPayload() + [];

        $quote = $this->postJson('/dispatcher-pro/courier/orders/quote', $body)->assertOk();
        $this->assertGreaterThan(0, $quote->json('quote.total_price'));

        $this->getJson('/dispatcher-pro/courier/orders/eligible-drivers')->assertOk()->assertJsonPath('drivers.0.name', 'Asha');

        $created = $this->postJson('/dispatcher-pro/courier/orders', $body + ['dispatch' => 'assign', 'driver_id' => $driver->id])->assertOk();
        $order = CourierOrder::find($created->json('order_id'));
        $this->assertSame('assigned', $order->status);
        $this->assertSame('dispatcher', $order->channel);

        $this->postJson("/dispatcher-pro/courier/orders/{$order->id}/cancel")->assertOk();
        $this->assertSame('cancelled', $order->fresh()->status);

        $this->getJson('/dispatcher-pro/courier/orders/list')->assertOk()->assertJsonPath('results.0.order_no', $order->order_no);
    }

    // ---- the permission migration ----------------------------------------------------------

    private function runPermissionMigration(string $direction = 'up'): void
    {
        $migration = require base_path('modules/Courier/Database/migrations/2026_10_13_000004_seed_courier_dispatcher_permission.php');
        $migration->{$direction}();
    }

    private function makeAccessTables(): void
    {
        Schema::create('roles', function ($t) {
            $t->increments('id');
            $t->string('slug', 50)->unique();
            $t->string('name', 50);
            $t->string('description', 150)->nullable();
            $t->boolean('all')->default(false);
            $t->boolean('locked')->default(false);
            $t->timestamps();
        });
        Schema::create('permissions', function ($t) {
            $t->increments('id');
            $t->string('slug', 50)->unique();
            $t->string('name', 50);
            $t->string('description', 150)->nullable();
            $t->string('main_menu')->nullable();
            $t->string('sub_menu')->nullable();
            $t->string('main_link')->nullable();
            $t->string('sub_link')->nullable();
            $t->integer('sort')->nullable();
            $t->string('icon')->nullable();
            $t->timestamps();
        });
        Schema::create('permission_role', function ($t) {
            $t->unsignedInteger('role_id');
            $t->unsignedInteger('permission_id');
        });
    }

    private function roleWith(string $slug, array $permissionSlugs, array $flags = []): Role
    {
        $role = Role::unguarded(fn () => Role::query()->create(['slug' => $slug, 'name' => $slug] + $flags));
        foreach ($permissionSlugs as $p) {
            $perm = Permission::query()->firstOrCreate(['slug' => $p], ['name' => $p]);
            DB::table('permission_role')->insert(['role_id' => $role->id, 'permission_id' => $perm->id]);
        }

        return $role;
    }

    private function has(Role $role): bool
    {
        $perm = Permission::query()->where('slug', 'dispatcher-courier')->first();

        return $perm && DB::table('permission_role')->where('role_id', $role->id)->where('permission_id', $perm->id)->exists();
    }

    public function test_migration_grants_courier_to_dispatchers_and_admin_roles_only(): void
    {
        $this->makeAccessTables();
        $dispatcher = $this->roleWith('dispatcher', ['dispatcher-ride', 'dispatcher-drivers']);
        $superAdmin = $this->roleWith('super-admin', [], ['all' => true]);
        $locked = $this->roleWith('locked-role', [], ['locked' => true]);
        $driverOnly = $this->roleWith('support-agent', ['view-tickets']);

        $this->runPermissionMigration();

        $this->assertTrue($this->has($dispatcher));
        $this->assertTrue($this->has($superAdmin));
        $this->assertTrue($this->has($locked));
        $this->assertFalse($this->has($driverOnly), 'unrelated roles must not gain courier access');

        $perm = Permission::where('slug', 'dispatcher-courier')->first();
        $this->assertSame('dispatcher courier', $perm->main_menu);
    }

    public function test_migration_is_idempotent_and_reversible(): void
    {
        $this->makeAccessTables();
        $dispatcher = $this->roleWith('dispatcher', ['dispatcher-ride']);

        $this->runPermissionMigration();
        $this->runPermissionMigration(); // running twice must not duplicate anything

        $this->assertSame(1, Permission::where('slug', 'dispatcher-courier')->count());
        $this->assertSame(1, DB::table('permission_role')
            ->where('role_id', $dispatcher->id)
            ->where('permission_id', Permission::where('slug', 'dispatcher-courier')->value('id'))->count());

        $this->runPermissionMigration('down');

        $this->assertNull(Permission::where('slug', 'dispatcher-courier')->first());
        $this->assertSame(1, DB::table('permission_role')->where('role_id', $dispatcher->id)->count(), 'only the courier grant is removed');
    }
}
