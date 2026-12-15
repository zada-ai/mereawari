<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Dispatch-Mode
 *
 * How a job reaches drivers. Mirrors requests.dispatch_mode.
 */
enum CourierDispatchMode: string
{
    case Instant = 'instant';
    case Pool = 'pool';
    case Assigned = 'assigned';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
