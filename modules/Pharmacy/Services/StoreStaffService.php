<?php

namespace Modules\Pharmacy\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\Enums\PharmacyStoreStaffRole;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStoreOwner;
use Modules\Pharmacy\Models\PharmacyStoreStaff;

/**
 * @group Pharmacy-Service-Store-Staff
 *
 * Create, update, deactivate, and list staff for a store owner.
 */
class StoreStaffService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(PharmacyStoreOwner $owner, array $data, ?int $invitedByUserId = null): PharmacyStoreStaff
    {
        $role = PharmacyStoreStaffRole::from($data['role']);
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

            $staff = PharmacyStoreStaff::query()->updateOrCreate(
                ['pharmacy_store_owner_id' => $owner->id, 'user_id' => $user->id],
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
    public function update(PharmacyStoreStaff $staff, array $data): PharmacyStoreStaff
    {
        $role = PharmacyStoreStaffRole::from($data['role']);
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

    public function deactivate(PharmacyStoreStaff $staff): PharmacyStoreStaff
    {
        $staff->update(['active' => false]);

        return $staff->fresh(['user', 'branches']);
    }

    /**
     * @return Collection<int, PharmacyStoreStaff>
     */
    public function listForOwner(PharmacyStoreOwner $owner): Collection
    {
        return PharmacyStoreStaff::query()
            ->with(['user', 'branches'])
            ->where('pharmacy_store_owner_id', $owner->id)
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
    private function validateBranchesForOwner(PharmacyStoreOwner $owner, array $branchIds): void
    {
        if ($branchIds === []) {
            throw ValidationException::withMessages(['branch_ids' => ['Select at least one branch.']]);
        }

        $validCount = PharmacyStore::query()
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
    private function validateRoleBranchConstraints(PharmacyStoreStaffRole $role, array $branchIds): void
    {
        if ($role === PharmacyStoreStaffRole::BranchManager && count($branchIds) !== 1) {
            throw ValidationException::withMessages(['branch_ids' => ['Branch managers must be assigned to exactly one branch.']]);
        }
    }

    private function assertUserCanBecomeStaff(User $user, PharmacyStoreOwner $owner): void
    {
        if (PharmacyStoreOwner::query()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['email' => ['This user is already a store owner and cannot be added as staff.']]);
        }

        $existingStaff = PharmacyStoreStaff::query()
            ->where('user_id', $user->id)
            ->where('pharmacy_store_owner_id', '!=', $owner->id)
            ->exists();

        if ($existingStaff) {
            throw ValidationException::withMessages(['email' => ['This user is already staff for another store owner.']]);
        }
    }
}
