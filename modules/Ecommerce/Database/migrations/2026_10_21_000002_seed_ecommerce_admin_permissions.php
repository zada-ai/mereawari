<?php

use App\Models\Access\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two permissions that split the marketplace admin: `ecommerce-support` (orders and returns actions) and
 * `ecommerce-finance` (payouts, adjustments, gateway refunds). Every role that can already open the admin dashboard
 * receives both, so no existing admin loses a capability; remove them from a role in the roles screen to restrict it.
 */
return new class extends Migration
{
    private const SLUGS = ['ecommerce-support' => 'ecommerce support', 'ecommerce-finance' => 'ecommerce finance'];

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
        $roleIds = $roleIds->merge(DB::table('roles')->where(fn ($q) => $q->where('all', true)->orWhere('locked', true)->orWhereIn('slug', ['admin', 'super-admin']))->pluck('id'))->unique();

        foreach (self::SLUGS as $slug => $name) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => $name.' actions', 'main_menu' => 'ecommerce', 'sub_menu' => null, 'main_link' => 'ecommerce']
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

        foreach (array_keys(self::SLUGS) as $slug) {
            if ($permission = Permission::query()->where('slug', $slug)->first()) {
                DB::table('permission_role')->where('permission_id', $permission->id)->delete();
                $permission->delete();
            }
        }
    }
};
