<?php

namespace Modules\Grocery\Services;

use Illuminate\Support\Collection;
use Modules\Grocery\Enums\GroceryStoreStaffRole;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Models\GroceryStoreOwner;
use Modules\Grocery\Models\GroceryStoreStaff;

/**
 * @group Grocery-Service-Store-Portal-Context
 *
 * Resolves the authenticated store-portal actor, active branch, and permission flags.
 */
class StorePortalContext
{
    public const SESSION_STORE_KEY = 'grocery_store_id';

    private ?StorePortalActor $actor = null;

    public function actor(): StorePortalActor
    {
        if ($this->actor) {
            return $this->actor;
        }

        $userId = (int) auth()->id();

        $owner = GroceryStoreOwner::query()
            ->with('user')
            ->where('user_id', $userId)
            ->first();

        if ($owner) {
            $this->actor = new StorePortalActor(
                StorePortalActor::TYPE_OWNER,
                $owner,
            );

            return $this->actor;
        }

        $staff = GroceryStoreStaff::query()
            ->with(['owner.user', 'branches', 'user'])
            ->where('user_id', $userId)
            ->where('active', true)
            ->first();

        if (! $staff) {
            abort(403, 'Store portal access not found.');
        }

        $this->actor = new StorePortalActor(
            StorePortalActor::TYPE_STAFF,
            $staff->owner,
            $staff,
        );

        return $this->actor;
    }

    public function owner(): GroceryStoreOwner
    {
        return $this->actor()->owner;
    }

    public function staff(): ?GroceryStoreStaff
    {
        return $this->actor()->staff;
    }

    public function isOwner(): bool
    {
        return $this->actor()->isOwner();
    }

    public function isStaff(): bool
    {
        return $this->actor()->isStaff();
    }

    public function ownerUserId(): int
    {
        return (int) $this->owner()->user_id;
    }

    /**
     * @return array<int, int>
     */
    public function branchIds(): array
    {
        return $this->branches()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return Collection<int, GroceryStore>
     */
    public function branches(): Collection
    {
        if ($this->isOwner()) {
            return GroceryStore::query()
                ->where('user_id', $this->ownerUserId())
                ->orderBy('name')
                ->get();
        }

        return $this->staff()
            ->branches()
            ->orderBy('name')
            ->get();
    }

    /**
     * Active branch id from X-Grocery-Store-Id / grocery_store_id (mobile), session, or fallback.
     */
    public function currentStoreId(): ?int
    {
        $allowedIds = $this->branchIds();

        $requestedId = request()->header('X-Grocery-Store-Id')
            ?? request()->query('grocery_store_id')
            ?? request()->input('grocery_store_id');

        if ($requestedId !== null && $requestedId !== '') {
            $requestedId = (int) $requestedId;
            if (in_array($requestedId, $allowedIds, true)) {
                return $requestedId;
            }
        }

        $sessionId = session(self::SESSION_STORE_KEY);

        if ($sessionId && in_array((int) $sessionId, $allowedIds, true)) {
            return (int) $sessionId;
        }

        $default = GroceryStore::query()
            ->whereIn('id', $allowedIds)
            ->where('approve', true)
            ->where('active', true)
            ->orderBy('name')
            ->value('id');

        if ($default) {
            session([self::SESSION_STORE_KEY => $default]);

            return (int) $default;
        }

        $fallback = GroceryStore::query()
            ->whereIn('id', $allowedIds)
            ->orderBy('name')
            ->value('id');

        if ($fallback) {
            session([self::SESSION_STORE_KEY => $fallback]);
        }

        return $fallback ? (int) $fallback : null;
    }

    public function currentStore(): ?GroceryStore
    {
        $storeId = $this->currentStoreId();

        if (! $storeId) {
            return null;
        }

        return GroceryStore::query()
            ->whereIn('id', $this->branchIds())
            ->find($storeId);
    }

    public function resolveCurrentStore(): GroceryStore
    {
        return GroceryStore::query()
            ->whereIn('id', $this->branchIds())
            ->findOrFail($this->currentStoreId());
    }

    public function setCurrentStore(int $storeId): GroceryStore
    {
        $store = GroceryStore::query()
            ->whereIn('id', $this->branchIds())
            ->findOrFail($storeId);

        session([self::SESSION_STORE_KEY => $store->id]);

        return $store;
    }

    public function ownedStore(int $storeId): GroceryStore
    {
        return GroceryStore::query()
            ->whereIn('id', $this->branchIds())
            ->findOrFail($storeId);
    }

    /** Portal access level: owner_pending, branch_setup, or full. */
    public function accessLevel(): string
    {
        $owner = $this->owner();

        if (! $owner->approve || ! $owner->active) {
            return 'owner_pending';
        }

        if ($this->actor()->isStaff() && ! $this->staff()?->active) {
            return 'owner_pending';
        }

        $liveBranch = GroceryStore::query()
            ->whereIn('id', $this->branchIds())
            ->where('approve', true)
            ->where('active', true)
            ->exists();

        if (! $liveBranch) {
            return 'branch_setup';
        }

        return 'full';
    }

    public function branchIsOperational(): bool
    {
        $store = $this->currentStore();

        return $store && $store->approve && $store->active;
    }

    public function canManageOrders(): bool
    {
        if ($this->accessLevel() !== 'full') {
            return false;
        }

        return $this->branchIsOperational();
    }

    /** Whether the store portal's counter POS is available for the active actor/branch. */
    public function canUsePos(): bool
    {
        if ((int) get_settings('grocery_pos_enabled') !== 1) {
            return false;
        }

        return $this->canManageOrders();
    }

    /** Whether the actor can manage the branch catalog (owners and managers). */
    public function canManageInventory(): bool
    {
        if (! $this->branchIsOperational() || $this->accessLevel() !== 'full') {
            return false;
        }

        if ($this->isOwner()) {
            return true;
        }

        $role = $this->actor()->staffRole();

        return in_array($role, [GroceryStoreStaffRole::AreaManager, GroceryStoreStaffRole::BranchManager], true);
    }

    public function canManagePromos(): bool
    {
        return $this->canManageInventory();
    }

    public function canManageStaff(): bool
    {
        return $this->isOwner();
    }

    public function canViewReports(): bool
    {
        if ($this->accessLevel() !== 'full') {
            return false;
        }

        if ($this->isOwner()) {
            return true;
        }

        $role = $this->actor()->staffRole();

        return in_array($role, [GroceryStoreStaffRole::AreaManager, GroceryStoreStaffRole::BranchManager], true);
    }

    public function canEditPayout(): bool
    {
        return $this->isOwner();
    }

    public function canManageBranchProfile(): bool
    {
        if ($this->isOwner()) {
            return true;
        }

        $role = $this->actor()->staffRole();

        return in_array($role, [GroceryStoreStaffRole::AreaManager, GroceryStoreStaffRole::BranchManager], true);
    }

    public function canManageOwnerDocuments(): bool
    {
        return $this->isOwner();
    }

    public function canManageBranchDocuments(): bool
    {
        if ($this->isOwner()) {
            return true;
        }

        $role = $this->actor()->staffRole();

        return in_array($role, [GroceryStoreStaffRole::AreaManager, GroceryStoreStaffRole::BranchManager], true);
    }

    /**
     * Shared Inertia props for store portal pages (actor, branches, permissions).
     *
     * @return array<string, mixed>
     */
    public function inertiaProps(): array
    {
        $owner = $this->owner();
        $store = $this->currentStore();
        $actor = $this->actor();

        return [
            'storePortal' => [
                'owner' => [
                    'id' => $owner->id,
                    'company_name' => $owner->company_name,
                    'approve' => $owner->approve,
                    'status' => $owner->status,
                    'owner_name' => $owner->owner_name,
                ],
                'actorType' => $actor->type,
                'staffRole' => $actor->staffRole()?->value,
                'roleLabel' => $actor->roleLabel(),
                'currentStore' => $store ? [
                    'id' => $store->id,
                    'name' => $store->name,
                    'slug' => $store->slug,
                    'approve' => $store->approve,
                    'active' => $store->active,
                    'is_open' => $store->is_open,
                ] : null,
                'branches' => $this->branches()->map(fn (GroceryStore $branch) => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'branch_code' => $branch->branch_code,
                    'approve' => $branch->approve,
                    'active' => $branch->active,
                    'is_open' => $branch->is_open,
                ])->values()->all(),
                'accessLevel' => $this->accessLevel(),
                'canManageInventory' => $this->canManageInventory(),
                'canManageOrders' => $this->canManageOrders(),
                'canUsePos' => $this->canUsePos(),
                'canManageStaff' => $this->canManageStaff(),
                'canViewReports' => $this->canViewReports(),
                'canEditPayout' => $this->canEditPayout(),
                'canManagePromos' => $this->canManagePromos(),
                'canManageBranchProfile' => $this->canManageBranchProfile(),
                'canManageOwnerDocuments' => $this->canManageOwnerDocuments(),
                'canManageBranchDocuments' => $this->canManageBranchDocuments(),
                'orderAutoCancelMins' => max((int) (get_settings('grocery_order_auto_cancel_mins') ?: 15), 1),
            ],
            'app_for' => env('APP_FOR'),
            'firebaseConfig' => [
                'apiKey' => get_firebase_settings('firebase_api_key'),
                'authDomain' => get_firebase_settings('firebase_auth_domain'),
                'databaseURL' => get_firebase_settings('firebase_database_url'),
                'projectId' => get_firebase_settings('firebase_project_id'),
                'storageBucket' => get_firebase_settings('firebase_storage_bucket'),
                'messagingSenderId' => get_firebase_settings('firebase_messaging_sender_id'),
                'appId' => get_firebase_settings('firebase_app_id'),
            ],
        ];
    }
}
