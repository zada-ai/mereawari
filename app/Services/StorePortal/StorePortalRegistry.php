<?php

namespace App\Services\StorePortal;

/**
 * @group Store-Portal-Registry
 *
 * Reads the 'store_portal' descriptor from config/admin_modules.php for each
 * module, so the shared merchant login (App\Http\Controllers\StorePortal\
 * AuthController) can check owner/staff records across modules without any
 * module-specific code in the shared layer. See the doc block at the top of
 * config/admin_modules.php for the shape of each descriptor.
 */
class StorePortalRegistry
{
    /**
     * All modules that define a 'store_portal' descriptor, keyed by module id.
     *
     * @return array<string, array<string, mixed>>
     */
    public function modules(): array
    {
        $modules = [];

        foreach (config('admin_modules', []) as $key => $descriptor) {
            if (! empty($descriptor['store_portal'])) {
                $modules[$key] = $descriptor['store_portal'];
            }
        }

        return $modules;
    }

    /**
     * A single module's store-portal descriptor, or null if it doesn't define one.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $moduleKey): ?array
    {
        return $this->modules()[$moduleKey] ?? null;
    }

    /** Whether an email exists as an owner or staff row in this module, regardless of readiness. */
    public function emailBelongsToModule(string $moduleKey, string $email): bool
    {
        $descriptor = $this->find($moduleKey);

        if (! $descriptor) {
            return false;
        }

        $ownerModel = $descriptor['owner_model'] ?? null;
        if ($ownerModel && class_exists($ownerModel)
            && $ownerModel::query()->whereHas('user', fn ($q) => $q->where('email', $email))->exists()) {
            return true;
        }

        $staffModel = $descriptor['staff_model'] ?? null;
        if ($staffModel && class_exists($staffModel)
            && $staffModel::query()->whereHas('user', fn ($q) => $q->where('email', $email))->exists()) {
            return true;
        }

        return false;
    }
}
