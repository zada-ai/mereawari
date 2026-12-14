<?php

namespace Tests\Feature\Courier;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class CourierPermissionsTest extends CourierTestCase
{
    private const PAGES = [
        'courier-dashboard', 'courier-orders', 'courier-failures', 'courier-reasons', 'courier-pricing', 'courier-promos',
        'courier-categories', 'courier-ratings', 'courier-reports', 'courier-disputes', 'courier-settings',
    ];

    private function permissionsOf(string $routeName): array
    {
        return collect(Route::getRoutes()->getByName($routeName)->gatherMiddleware())
            ->filter(fn ($m) => is_string($m) && str_contains($m, 'RouteNeedsPermission:') || (is_string($m) && str_starts_with($m, 'permission:')))
            ->map(fn ($m) => substr($m, strrpos($m, ':') + 1))
            ->values()->all();
    }

    // ---- who may open which page -----------------------------------------------------------

    public function test_every_courier_admin_route_needs_exactly_one_page_permission(): void
    {
        $admin = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'courier/admin'));

        $this->assertGreaterThan(50, $admin->count());
        foreach ($admin as $route) {
            $perms = collect($route->gatherMiddleware())
                ->filter(fn ($m) => is_string($m) && str_contains($m, 'RouteNeedsPermission:courier-') || (is_string($m) && str_starts_with($m, 'permission:courier-')))
                ->map(fn ($m) => substr($m, strrpos($m, ':') + 1))->values()->all();

            $this->assertCount(1, $perms, $route->uri().' needs one page permission');
            $this->assertContains($perms[0], self::PAGES, $route->uri());
        }
    }

    public function test_each_page_maps_to_its_own_permission(): void
    {
        $expected = [
            'courier.admin.dashboard' => 'courier-dashboard',
            'courier.admin.dashboard.stats' => 'courier-dashboard',
            'courier.admin.orders.index' => 'courier-orders',
            'courier.admin.orders.create' => 'courier-orders',
            'courier.admin.orders.cancel' => 'courier-orders',
            'courier.admin.orders.invoice' => 'courier-orders',
            'courier.admin.orders.payout.withhold' => 'courier-orders',
            'courier.admin.orders.return.waive' => 'courier-orders',
            'courier.admin.failures.index' => 'courier-failures',
            'courier.admin.failures.approve' => 'courier-failures',
            'courier.admin.cancellation-reasons.index' => 'courier-reasons',
            'courier.admin.failure-reasons.store' => 'courier-reasons',
            'courier.admin.pricing.index' => 'courier-pricing',
            'courier.admin.pricing.tiers.store' => 'courier-pricing',
            'courier.admin.promos.index' => 'courier-promos',
            'courier.admin.categories.index' => 'courier-categories',
            'courier.admin.ratings.index' => 'courier-ratings',
            'courier.admin.reports.index' => 'courier-reports',
            'courier.admin.reports.export' => 'courier-reports',
            'courier.admin.disputes.index' => 'courier-disputes',
            'courier.admin.disputes.approve' => 'courier-disputes',
            'courier.admin.settings' => 'courier-settings',
            'courier.admin.settings.update' => 'courier-settings',
        ];

        foreach ($expected as $name => $slug) {
            $this->assertSame([$slug], $this->permissionsOf($name), $name);
        }
    }

    public function test_dispatcher_pro_keeps_its_own_permission_and_none_of_the_page_ones(): void
    {
        foreach (['courier.pro.orders.index', 'courier.pro.orders.store', 'courier.pro.orders.cancel'] as $name) {
            $this->assertSame(['dispatcher-courier'], $this->permissionsOf($name), $name);
        }
    }

    // ---- the migration that creates them -----------------------------------------------------

    private function migration(string $direction = 'up'): void
    {
        (require base_path('modules/Courier/Database/migrations/2026_10_22_000011_seed_courier_page_permissions.php'))->{$direction}();
    }

    private function accessTables(): void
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

    private function role(string $slug, array $permissions = [], array $flags = []): Role
    {
        $role = Role::unguarded(fn () => Role::query()->create(['slug' => $slug, 'name' => $slug] + $flags));
        foreach ($permissions as $p) {
            $perm = Permission::query()->firstOrCreate(['slug' => $p], ['name' => $p]);
            DB::table('permission_role')->insert(['role_id' => $role->id, 'permission_id' => $perm->id]);
        }

        return $role;
    }

    private function slugsOf(Role $role): array
    {
        return DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('role_id', $role->id)->pluck('slug')->sort()->values()->all();
    }

    public function test_the_migration_gives_every_existing_admin_every_page_and_nobody_else(): void
    {
        $this->accessTables();
        $dashboardAdmin = $this->role('ops', ['access-dashboard']);
        $superAdmin = $this->role('boss', [], ['all' => true]);
        $locked = $this->role('system', [], ['locked' => true]);
        $dispatcher = $this->role('dispatcher', ['dispatcher-ride', 'dispatcher-courier']);
        $driverRole = $this->role('driver', []);

        $this->migration();

        $everyPage = collect(self::PAGES)->sort()->values()->all();
        $this->assertSame(collect(array_merge($everyPage, ['access-dashboard']))->sort()->values()->all(), $this->slugsOf($dashboardAdmin));
        $this->assertSame($everyPage, $this->slugsOf($superAdmin));
        $this->assertSame($everyPage, $this->slugsOf($locked));
        $this->assertSame(['dispatcher-courier', 'dispatcher-ride'], $this->slugsOf($dispatcher), 'dispatchers get no admin pages');
        $this->assertSame([], $this->slugsOf($driverRole));
        $this->assertSame('courier', Permission::query()->where('slug', 'courier-reports')->value('main_menu'));
    }

    public function test_running_it_twice_changes_nothing_and_down_removes_everything(): void
    {
        $this->accessTables();
        $admin = $this->role('ops', ['access-dashboard']);

        $this->migration();
        $this->migration();
        $this->assertSame(count(self::PAGES), Permission::query()->where('slug', 'like', 'courier-%')->count());
        $this->assertSame(count(self::PAGES) + 1, DB::table('permission_role')->where('role_id', $admin->id)->count());

        $this->migration('down');
        $this->assertSame(0, Permission::query()->where('slug', 'like', 'courier-%')->count());
        $this->assertSame(['access-dashboard'], $this->slugsOf($admin), 'only the courier ones go');
    }

    public function test_the_migration_is_quiet_without_the_access_tables(): void
    {
        $this->migration();
        $this->migration('down');

        $this->assertFalse(Schema::hasTable('permissions'));
    }

    // ---- uninstall ---------------------------------------------------------------------------

    public function test_uninstall_asks_first_and_does_nothing_if_declined(): void
    {
        $this->seedPricing();
        $this->createJob();

        $this->artisan('courier:uninstall')->expectsConfirmation('Uninstall the Courier addon? All courier jobs, pricing and settings are deleted and cannot be restored.', 'no')
            ->expectsOutputToContain('Uninstall cancelled.')->assertFailed();

        $this->assertTrue(Schema::hasTable('courier_orders'));
        $this->assertSame(1, DB::table('courier_orders')->count());
    }

    public function test_uninstall_removes_tables_settings_files_and_migration_records_but_nothing_else(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $this->setting('some_other_module_setting', 'keep me');
        $this->seedPricing();
        $this->createJob();
        DB::table('migrations')->insert(['migration' => '2020_01_01_000000_some_other_module', 'batch' => 1]);

        $wrappers = sys_get_temp_dir().'/courier-wrappers-'.uniqid();
        mkdir($wrappers.'/admin', 0777, true);
        file_put_contents($wrappers.'/admin/x.vue', 'x');
        config(['courier.wrapper_dir' => $wrappers]);
        Storage::fake('public');
        Storage::disk('public')->put('courier/categories/a.jpg', 'x');
        Storage::disk('public')->put('uploads/courier/disputes/b.jpg', 'x');
        Storage::disk('public')->put('uploads/other-module/keep.jpg', 'x');

        $this->artisan('courier:uninstall --force')->expectsOutputToContain('Courier addon uninstalled.')->assertSuccessful();

        foreach (['courier_orders', 'courier_stops', 'courier_parcels', 'courier_pricing_rules', 'courier_disputes', 'courier_cancellation_reasons', 'courier_promo_codes', 'courier_parcel_categories'] as $table) {
            $this->assertFalse(Schema::hasTable($table), "$table is gone");
        }
        $this->assertSame(0, DB::table('migrations')->where('migration', 'like', '%courier%')->count());
        $this->assertSame(1, DB::table('migrations')->where('migration', '2020_01_01_000000_some_other_module')->count(), 'other modules\' records stay');
        $this->assertNull(DB::table('settings')->where('name', 'courier-delivery-addon')->first());
        $this->assertNull(DB::table('settings')->where('name', 'courier_pool_radius_km')->first());
        $this->assertSame('keep me', DB::table('settings')->where('name', 'some_other_module_setting')->value('value'));
        $this->assertDirectoryDoesNotExist($wrappers);
        Storage::disk('public')->assertMissing('courier/categories/a.jpg');
        Storage::disk('public')->assertMissing('uploads/courier/disputes/b.jpg');
        Storage::disk('public')->assertExists('uploads/other-module/keep.jpg');
        $this->assertTrue(Schema::hasTable('users'), 'shared tables stay');
    }

    public function test_uninstall_can_keep_uploaded_files(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('uploads/courier/disputes/b.jpg', 'x');
        config(['courier.wrapper_dir' => sys_get_temp_dir().'/courier-none-'.uniqid()]);

        $this->artisan('courier:uninstall --force --keep-uploads')->assertSuccessful();

        Storage::disk('public')->assertExists('uploads/courier/disputes/b.jpg');
        $this->assertFalse(Schema::hasTable('courier_orders'));
    }

    public function test_uninstalling_twice_is_harmless(): void
    {
        config(['courier.wrapper_dir' => sys_get_temp_dir().'/courier-none-'.uniqid()]);

        $this->artisan('courier:uninstall --force')->assertSuccessful();
        $this->artisan('courier:uninstall --force')->assertSuccessful();
    }

    public function test_uninstall_removes_the_permissions_and_the_customer_notification_wording(): void
    {
        $this->accessTables();
        $admin = $this->role('ops', ['access-dashboard']);
        $this->migration();
        $this->role('dispatcher', ['dispatcher-courier']);
        Schema::create('notification_channels', function ($t) {
            $t->increments('id');
            $t->string('topics')->nullable();
            $t->timestamps();
        });
        Schema::create('notification_channels_translations', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('notification_channel_id');
            $t->string('locale')->nullable();
        });
        DB::table('notification_channels')->insert([['topics' => 'Courier Customer Order Placed'], ['topics' => 'Food Customer Order Placed']]);
        DB::table('notification_channels_translations')->insert(['notification_channel_id' => 1, 'locale' => 'en']);
        config(['courier.wrapper_dir' => sys_get_temp_dir().'/courier-none-'.uniqid()]);

        $this->artisan('courier:uninstall --force')->assertSuccessful();

        $this->assertSame(0, Permission::query()->where('slug', 'like', 'courier-%')->orWhere('slug', 'dispatcher-courier')->count());
        $this->assertSame(['access-dashboard'], $this->slugsOf($admin));
        $this->assertSame(['Food Customer Order Placed'], DB::table('notification_channels')->pluck('topics')->all());
        $this->assertSame(0, DB::table('notification_channels_translations')->count());
    }
}
