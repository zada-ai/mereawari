<?php

use App\Models\Access\Permission;
use App\Models\Access\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets Dispatcher Pro staff book and manage courier jobs.
 *
 * Dispatcher and Dispatcher Pro share one role, so this single permission covers both portals
 * (only Dispatcher Pro has Courier screens). It is granted to roles that can already book rides
 * as a dispatcher, plus the locked/all-access admin roles. Admins can change this per role in the
 * existing roles UI afterwards.
 */
return new class extends Migration
{
    private const SLUG = 'dispatcher-courier';

    private function hasAccessTables(): bool
    {
        return Schema::hasTable('permissions') && Schema::hasTable('roles') && Schema::hasTable('permission_role');
    }

    public function up(): void
    {
        // The roles/permissions tables come from the core app; skip quietly if they are absent.
        if (! $this->hasAccessTables()) {
            return;
        }

        $permission = Permission::firstOrCreate(
            ['slug' => self::SLUG],
            [
                'name' => self::SLUG,
                'description' => 'dispatcher courier jobs',
                'main_menu' => 'dispatcher courier',
                'sub_menu' => null,
                'main_link' => 'dispatcher courier',
            ]
        );

        $roleIds = Role::query()
            ->where(function ($q) {
                $q->where('all', true)
                    ->orWhere('locked', true)
                    ->orWhereIn('slug', ['admin', 'super-admin']);
            })
            ->orWhereHas('permissions', fn ($q) => $q->where('slug', 'dispatcher-ride'))
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            $exists = DB::table('permission_role')
                ->where('role_id', $roleId)
                ->where('permission_id', $permission->id)
                ->exists();

            if (! $exists) {
                DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permission->id]);
            }
        }
    }

    public function down(): void
    {
        if (! $this->hasAccessTables()) {
            return;
        }

        $permission = Permission::query()->where('slug', self::SLUG)->first();

        if ($permission) {
            DB::table('permission_role')->where('permission_id', $permission->id)->delete();
            $permission->delete();
        }
    }
};
