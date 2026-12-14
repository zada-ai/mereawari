<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Order-Channel
 *
 * Who created the job.
 */
enum CourierOrderChannel: string
{
    case App = 'app';
    case Dispatcher = 'dispatcher';
    case Ecommerce = 'ecommerce';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
