<?php

namespace Modules\Ecommerce\Services;

use Modules\Ecommerce\Enums\EcommerceStoreStaffRole;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Models\EcommerceStoreStaff;

/**
 * @group Ecommerce-Service-Store-Portal-Actor
 *
 * Value object for the authenticated store-portal owner or staff actor.
 */
class StorePortalActor
{
    public const TYPE_OWNER = 'owner';

    public const TYPE_STAFF = 'staff';

    public function __construct(
        public readonly string $type,
        public readonly EcommerceStoreOwner $owner,
        public readonly ?EcommerceStoreStaff $staff = null,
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

    public function staffRole(): ?EcommerceStoreStaffRole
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
