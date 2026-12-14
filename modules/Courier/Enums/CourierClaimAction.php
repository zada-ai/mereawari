<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Claim-Action
 *
 * Audit actions on a pool job's claim history.
 */
enum CourierClaimAction: string
{
    case Claimed = 'claimed';
    case Released = 'released';
    case Expired = 'expired';
    case Reassigned = 'reassigned';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
