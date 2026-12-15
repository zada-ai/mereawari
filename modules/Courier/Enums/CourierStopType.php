<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Stop-Type
 *
 * Whether a stop is a parcel pickup or a drop-off.
 */
enum CourierStopType: string
{
    case Pickup = 'pickup';
    case Dropoff = 'dropoff';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
