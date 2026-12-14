<?php

namespace Modules\Grocery\Services;

use Modules\Grocery\Enums\GroceryStoreStaffRole;
use Modules\Grocery\Models\GroceryStoreOwner;
use Modules\Grocery\Models\GroceryStoreStaff;

/**
 * @group Grocery-Service-Store-Portal-Actor
 *
 * Value object for the authenticated store-portal owner or staff actor.
 */
class StorePortalActor
{
    public const TYPE_OWNER = 'owner';

    public const TYPE_STAFF = 'staff';

    public function __construct(
        public readonly string $type,
        public readonly GroceryStoreOwner $owner,
        public readonly ?GroceryStoreStaff $staff = null,
    ) {
    }

    public function isOwner(): bool
    {
        return $this->type === self::TYPE_OWNER;
    }

    public function isStaff(): bool
    {
        return $this->type === self::TYPE_STAFF;
    }

    public function staffRole(): ?GroceryStoreStaffRole
    {
        return $this->staff?->role;
    }

    public function roleLabel(): string
    {
        if ($this->isOwner()) {
            return 'Store owner';
        }

        return $this->staff?->role_label ?? 'Staff';
    }
}
