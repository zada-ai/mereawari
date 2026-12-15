<?php

use App\Models\Access\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One permission per Courier admin page, so a role can be given (say) Reports but not Pricing.
 *
 * Every role that can already open the admin dashboard, plus the all-access/locked/admin roles, is granted all of them,
 * so no existing admin loses a page. Take a permission off a role in the roles screen to restrict it. Dispatcher Pro
 * keeps its own `dispatcher-courier` permission and is not affected.
 */
return new class extends Migration
{
    /** slug => the page it opens */
    private const PAGES = [
        'courier-dashboard' => 'dashboard',
        'courier-orders' => 'jobs, new job, invoices and the money actions on a job',
        'courier-failures' => 'failed jobs review',
        'courier-reasons' => 'cancellation and driver failure reasons',
        'courier-pricing' => 'pricing and sizes',
        'courier-promos' => 'promo codes',
        'courier-categories' => 'parcel categories',
        'courier-ratings' => 'ratings',
        'courier-reports' => 'reports',
        'courier-disputes' => 'problem reports and refunds',
        'courier-settings' => 'settings',
    ];

    private function ready(): bool
    {
        return Schema::hasTable('permissions') && Schema::hasTable('roles') && Schema::hasTable('permission_role');
    }

    public function up(): void
    {
        if (! $this->ready()) {
            return;
        }

        $dashboard = Permission::query()->where('slug', 'access-dashboard')->first();
        $roleIds = $dashboard ? DB::table('permission_role')->where('permission_id', $dashboard->id)->pluck('role_id') : collect();
        $roleIds = $roleIds->merge(
            DB::table('roles')->where(fn ($q) => $q->where('all', true)->orWhere('locked', true)->orWhereIn('slug', ['admin', 'super-admin']))->pluck('id')
        )->unique();

        foreach (self::PAGES as $slug => $page) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => 'courier '.$page, 'main_menu' => 'courier', 'sub_menu' => str_replace('courier-', '', $slug), 'main_link' => 'courier']
            );

            foreach ($roleIds as $roleId) {
                if (! DB::table('permission_role')->where('role_id', $roleId)->where('permission_id', $permission->id)->exists()) {
                    DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permission->id]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! $this->ready()) {
            return;
        }

        foreach (array_keys(self::PAGES) as $slug) {
            if ($permission = Permission::query()->where('slug', $slug)->first()) {
                DB::table('permission_role')->where('permission_id', $permission->id)->delete();
                $permission->delete();
            }
        }
    }
};
