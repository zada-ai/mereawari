<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Parcel-Status
 *
 * Per-parcel progress between its pickup and drop-off stops.
 */
enum CourierParcelStatus: string
{
    case Pending = 'pending';
    case PickedUp = 'picked_up';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Returned = 'returned';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
