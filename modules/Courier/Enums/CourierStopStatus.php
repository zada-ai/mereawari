<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Stop-Status
 *
 * Per-stop progress, tracked independently of the job.
 */
enum CourierStopStatus: string
{
    case Pending = 'pending';
    case Arrived = 'arrived';
    case Completed = 'completed';
    case Failed = 'failed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
