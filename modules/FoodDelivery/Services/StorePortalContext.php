<?php

namespace Modules\FoodDelivery\Services;

use Illuminate\Support\Collection;
use Modules\FoodDelivery\Enums\FoodStoreStaffRole;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\FoodStoreStaff;

/**
 * @group Food-Service-Store-Portal-Context
 *
 * Resolves the authenticated store-portal actor, active branch, and permission flags.
 */
class StorePortalContext
{
    public const SESSION_STORE_KEY = 'food_store_id';

    private ?StorePortalActor $actor = null;

    /**
     * Resolve and cache the current owner or staff portal actor.
     */
    public function actor(): StorePortalActor
    {
        if ($this->actor) {
            return $this->actor;
        }

        $userId = (int) auth()->id();

        $owner = FoodStoreOwner::query()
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

        $staff = FoodStoreStaff::query()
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

    /**
     * Store owner record for the current portal actor.
     */
    public function owner(): FoodStoreOwner
    {
        return $this->actor()->owner;
    }

    /**
     * Staff record when the actor is staff; null for owners.
     */
    public function staff(): ?FoodStoreStaff
    {
        return $this->actor()->staff;
    }

    /**
     * Whether the current actor is the store owner.
     */
    public function isOwner(): bool
    {
        return $this->actor()->isOwner();
    }

    /**
     * Whether the current actor is store staff.
     */
    public function isStaff(): bool
    {
        return $this->actor()->isStaff();
    }

    /**
     * User id of the store owner account.
     */
    public function ownerUserId(): int
    {
        return (int) $this->owner()->user_id;
    }

    /**
     * Branch store ids the actor can access.
     *
     * @return array<int, int>
     */
    public function branchIds(): array
    {
        return $this->branches()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Branches the actor can access (all owner branches or assigned staff branches).
     *
     * @return Collection<int, FoodStore>
     */
    public function branches(): Collection
    {
        if ($this->isOwner()) {
            return FoodStore::query()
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
     * Active branch id from X-Food-Store-Id / food_store_id (mobile), session, or fallback.
     *
     * Prefers a request header or query/body value when it belongs to the actor,
     * so Sanctum mobile clients can select a branch without a web session.
     */
    public function currentStoreId(): ?int
    {
        $allowedIds = $this->branchIds();

        $requestedId = request()->header('X-Food-Store-Id')
            ?? request()->query('food_store_id')
            ?? request()->input('food_store_id');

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

        $default = FoodStore::query()
            ->whereIn('id', $allowedIds)
            ->where('approve', true)
            ->where('active', true)
            ->orderBy('name')
            ->value('id');

        if ($default) {
            session([self::SESSION_STORE_KEY => $default]);

            return (int) $default;
        }

        $fallback = FoodStore::query()
            ->whereIn('id', $allowedIds)
            ->orderBy('name')
            ->value('id');

        if ($fallback) {
            session([self::SESSION_STORE_KEY => $fallback]);
        }

        return $fallback ? (int) $fallback : null;
    }

    /**
     * Current branch FoodStore model, or null when none is selected.
     */
    public function currentStore(): ?FoodStore
    {
        $storeId = $this->currentStoreId();

        if (! $storeId) {
            return null;
        }

        return FoodStore::query()
            ->whereIn('id', $this->branchIds())
            ->find($storeId);
    }

    /**
     * Current branch FoodStore or abort if missing.
     */
    public function resolveCurrentStore(): FoodStore
    {
        return FoodStore::query()
            ->whereIn('id', $this->branchIds())
            ->findOrFail($this->currentStoreId());
    }

    /**
     * Switch the session to an allowed branch and return it.
     */
    public function setCurrentStore(int $storeId): FoodStore
    {
        $store = FoodStore::query()
            ->whereIn('id', $this->branchIds())
            ->findOrFail($storeId);

        session([self::SESSION_STORE_KEY => $store->id]);

        return $store;
    }

    /**
     * Load a branch the actor is allowed to access, or fail.
     */
    public function ownedStore(int $storeId): FoodStore
    {
        return FoodStore::query()
            ->whereIn('id', $this->branchIds())
            ->findOrFail($storeId);
    }

    /**
     * Portal access level: owner_pending, branch_setup, or full.
     */
    public function accessLevel(): string
    {
        $owner = $this->owner();

        if (! $owner->approve || ! $owner->active) {
            return 'owner_pending';
        }

        if ($this->actor()->isStaff() && ! $this->staff()?->active) {
            return 'owner_pending';
        }

        $liveBranch = FoodStore::query()
            ->whereIn('id', $this->branchIds())
            ->where('approve', true)
            ->where('active', true)
            ->exists();

        if (! $liveBranch) {
            return 'branch_setup';
        }

        return 'full';
    }

    /**
     * Whether the current branch is approved and active.
     */
    public function branchIsOperational(): bool
    {
        $store = $this->currentStore();

        return $store && $store->approve && $store->active;
    }

    /**
     * Whether the actor can manage orders on the current branch.
     */
    public function canManageOrders(): bool
    {
        if ($this->accessLevel() !== 'full') {
            return false;
        }

        return $this->branchIsOperational();
    }

    /**
     * Whether the actor can manage the branch menu (owners and managers).
     */
    public function canManageMenu(): bool
    {
        if (! $this->branchIsOperational() || $this->accessLevel() !== 'full') {
            return false;
        }

        if ($this->isOwner()) {
            return true;
        }

        $role = $this->actor()->staffRole();

        return in_array($role, [FoodStoreStaffRole::AreaManager, FoodStoreStaffRole::BranchManager], true);
    }

    /**
     * Whether POS is enabled and the actor can place counter orders.
     */
    public function canUsePos(): bool
    {
        if ((int) get_settings('food_pos_enabled') !== 1) {
            return false;
        }

        return $this->canManageOrders();
    }

    /**
     * Whether the actor can manage staff (owners only).
     */
    public function canManageStaff(): bool
    {
        return $this->isOwner();
    }

    /**
     * Whether the actor can view reports for the current branch.
     */
    public function canViewReports(): bool
    {
        if ($this->accessLevel() !== 'full') {
            return false;
        }

        if ($this->isOwner()) {
            return true;
        }

        $role = $this->actor()->staffRole();

        return in_array($role, [FoodStoreStaffRole::AreaManager, FoodStoreStaffRole::BranchManager], true);
    }

    /**
     * Whether the actor can edit payout account details (owners only).
     */
    public function canEditPayout(): bool
    {
        return $this->isOwner();
    }

    /**
     * Whether the actor can manage branch promo codes.
     */
    public function canManagePromos(): bool
    {
        return $this->canManageMenu();
    }

    /**
     * Whether the actor can edit the branch profile.
     */
    public function canManageBranchProfile(): bool
    {
        if ($this->isOwner()) {
            return true;
        }

        $role = $this->actor()->staffRole();

        return in_array($role, [FoodStoreStaffRole::AreaManager, FoodStoreStaffRole::BranchManager], true);
    }

    /**
     * Whether the actor can manage owner KYC documents (owners only).
     */
    public function canManageOwnerDocuments(): bool
    {
        return $this->isOwner();
    }

    /**
     * Whether the actor can manage branch KYC documents.
     */
    public function canManageBranchDocuments(): bool
    {
        if ($this->isOwner()) {
            return true;
        }

        $role = $this->actor()->staffRole();

        return in_array($role, [FoodStoreStaffRole::AreaManager, FoodStoreStaffRole::BranchManager], true);
    }

    /**
     * Shared Inertia props for store portal pages (actor, branches, permissions, Firebase).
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
                'branches' => $this->branches()->map(fn (FoodStore $branch) => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'branch_code' => $branch->branch_code,
                    'approve' => $branch->approve,
                    'active' => $branch->active,
                    'is_open' => $branch->is_open,
                ])->values()->all(),
                'accessLevel' => $this->accessLevel(),
                'canManageMenu' => $this->canManageMenu(),
                'canManageOrders' => $this->canManageOrders(),
                'canUsePos' => $this->canUsePos(),
                'canManageStaff' => $this->canManageStaff(),
                'canViewReports' => $this->canViewReports(),
                'canEditPayout' => $this->canEditPayout(),
                'canManagePromos' => $this->canManagePromos(),
                'canManageBranchProfile' => $this->canManageBranchProfile(),
                'canManageOwnerDocuments' => $this->canManageOwnerDocuments(),
                'canManageBranchDocuments' => $this->canManageBranchDocuments(),
                'posEnabled' => (int) get_settings('food_pos_enabled') === 1,
                'orderAutoCancelMins' => max((int) (get_settings('food_order_auto_cancel_mins') ?: 15), 1),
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
