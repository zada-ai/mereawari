<?php

namespace Modules\Grocery\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Grocery\Enums\GroceryStoreStaffRole;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Models\GroceryStoreOwner;
use Modules\Grocery\Models\GroceryStoreStaff;

/**
 * @group Grocery-Service-Store-Staff
 *
 * Create, update, deactivate, and list staff for a store owner.
 */
class StoreStaffService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(GroceryStoreOwner $owner, array $data, ?int $invitedByUserId = null): GroceryStoreStaff
    {
        $role = GroceryStoreStaffRole::from($data['role']);
        $branchIds = $this->normalizeBranchIds($data['branch_ids'] ?? []);

        $this->validateBranchesForOwner($owner, $branchIds);
        $this->validateRoleBranchConstraints($role, $branchIds);

        return DB::transaction(function () use ($owner, $data, $role, $branchIds, $invitedByUserId) {
            $user = User::query()->where('email', $data['email'])->first();

            if ($user) {
                $this->assertUserCanBecomeStaff($user, $owner);
            } else {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'mobile' => $data['mobile'] ?? null,
                    'password' => bcrypt($data['password']),
                    'active' => true,
                ]);
            }

            if (! empty($data['password'])) {
                $user->update(['password' => bcrypt($data['password'])]);
            }

            if ($user->name !== $data['name']) {
                $user->update(['name' => $data['name']]);
            }

            $staff = GroceryStoreStaff::query()->updateOrCreate(
                ['grocery_store_owner_id' => $owner->id, 'user_id' => $user->id],
                [
                    'role' => $role->value,
                    'display_name' => $data['name'],
                    'phone' => $data['mobile'] ?? null,
                    'active' => true,
                    'invited_by_user_id' => $invitedByUserId,
                ]
            );

            $staff->branches()->sync($branchIds);

            return $staff->load(['user', 'branches']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(GroceryStoreStaff $staff, array $data): GroceryStoreStaff
    {
        $role = GroceryStoreStaffRole::from($data['role']);
        $branchIds = $this->normalizeBranchIds($data['branch_ids'] ?? []);

        $this->validateBranchesForOwner($staff->owner, $branchIds);
        $this->validateRoleBranchConstraints($role, $branchIds);

        return DB::transaction(function () use ($staff, $data, $role, $branchIds) {
            $staff->update([
                'role' => $role->value,
                'display_name' => $data['name'],
                'phone' => $data['mobile'] ?? null,
                'active' => array_key_exists('active', $data) ? (bool) $data['active'] : $staff->active,
            ]);

            if (! empty($data['password'])) {
                $staff->user?->update(['password' => bcrypt($data['password'])]);
            }

            if ($staff->user && $staff->user->name !== $data['name']) {
                $staff->user->update(['name' => $data['name']]);
            }

            $staff->branches()->sync($branchIds);

            return $staff->fresh(['user', 'branches']);
        });
    }

    public function deactivate(GroceryStoreStaff $staff): GroceryStoreStaff
    {
        $staff->update(['active' => false]);

        return $staff->fresh(['user', 'branches']);
    }

    /**
     * @return Collection<int, GroceryStoreStaff>
     */
    public function listForOwner(GroceryStoreOwner $owner): Collection
    {
        return GroceryStoreStaff::query()
            ->with(['user', 'branches'])
            ->where('grocery_store_owner_id', $owner->id)
            ->orderBy('display_name')
            ->get();
    }

    /**
     * @param  array<int, int|string>  $branchIds
     * @return array<int, int>
     */
    private function normalizeBranchIds(array $branchIds): array
    {
        return array_values(array_unique(array_map('intval', $branchIds)));
    }

    /**
     * @param  array<int, int>  $branchIds
     */
    private function validateBranchesForOwner(GroceryStoreOwner $owner, array $branchIds): void
    {
        if ($branchIds === []) {
            throw ValidationException::withMessages(['branch_ids' => ['Select at least one branch.']]);
        }

        $validCount = GroceryStore::query()
            ->where('user_id', $owner->user_id)
            ->whereIn('id', $branchIds)
            ->count();

        if ($validCount !== count($branchIds)) {
            throw ValidationException::withMessages(['branch_ids' => ['One or more selected branches are invalid.']]);
        }
    }

    /**
     * @param  array<int, int>  $branchIds
     */
    private function validateRoleBranchConstraints(GroceryStoreStaffRole $role, array $branchIds): void
    {
        if ($role === GroceryStoreStaffRole::BranchManager && count($branchIds) !== 1) {
            throw ValidationException::withMessages(['branch_ids' => ['Branch managers must be assigned to exactly one branch.']]);
        }
    }

    private function assertUserCanBecomeStaff(User $user, GroceryStoreOwner $owner): void
    {
        if (GroceryStoreOwner::query()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['email' => ['This user is already a store owner and cannot be added as staff.']]);
        }

        $existingStaff = GroceryStoreStaff::query()
            ->where('user_id', $user->id)
            ->where('grocery_store_owner_id', '!=', $owner->id)
            ->exists();

        if ($existingStaff) {
            throw ValidationException::withMessages(['email' => ['This user is already staff for another store owner.']]);
        }
    }
}
