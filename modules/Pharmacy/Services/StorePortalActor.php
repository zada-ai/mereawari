<?php

namespace Modules\Pharmacy\Services;

use Modules\Pharmacy\Enums\PharmacyStoreStaffRole;
use Modules\Pharmacy\Models\PharmacyStoreOwner;
use Modules\Pharmacy\Models\PharmacyStoreStaff;

/**
 * @group Pharmacy-Service-Store-Portal-Actor
 *
 * Value object for the authenticated store-portal owner or staff actor.
 */
class StorePortalActor
{
    public const TYPE_OWNER = 'owner';

    public const TYPE_STAFF = 'staff';

    public function __construct(
        public readonly string $type,
        public readonly PharmacyStoreOwner $owner,
        public readonly ?PharmacyStoreStaff $staff = null,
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

    public function staffRole(): ?PharmacyStoreStaffRole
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
