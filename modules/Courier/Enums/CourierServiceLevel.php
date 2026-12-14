<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Service-Level
 *
 * Delivery speed class for a courier job.
 */
enum CourierServiceLevel: string
{
    case Standard = 'standard';
    case Express = 'express';
    case Scheduled = 'scheduled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
