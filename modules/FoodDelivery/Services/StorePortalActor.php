<?php

namespace Modules\FoodDelivery\Services;

use Modules\FoodDelivery\Enums\FoodStoreStaffRole;
use Modules\FoodDelivery\Models\FoodStoreOwner;
use Modules\FoodDelivery\Models\FoodStoreStaff;

/**
 * @group Food-Service-Store-Portal-Actor
 *
 * Value object for the authenticated store-portal owner or staff actor.
 */
class StorePortalActor
{
    public const TYPE_OWNER = 'owner';

    public const TYPE_STAFF = 'staff';

    /**
     * StorePortalActor constructor.
     *
     * @param  string  $type
     * @param  FoodStoreOwner  $owner
     * @param  FoodStoreStaff|null  $staff
     */
    public function __construct(
        public readonly string $type,
        public readonly FoodStoreOwner $owner,
        public readonly ?FoodStoreStaff $staff = null,
    ) {
    }

    /**
     * Whether this actor is the store owner.
     */
    public function isOwner(): bool
    {
        return $this->type === self::TYPE_OWNER;
    }

    /**
     * Whether this actor is store staff.
     */
    public function isStaff(): bool
    {
        return $this->type === self::TYPE_STAFF;
    }

    /**
     * Staff role enum when the actor is staff; null for owners.
     */
    public function staffRole(): ?FoodStoreStaffRole
    {
        return $this->staff?->role;
    }

    /**
     * Human-readable role label for UI display.
     */
    public function roleLabel(): string
    {
        if ($this->isOwner()) {
            return 'Store owner';
        }

        return $this->staff?->role_label ?? 'Staff';
    }
}
