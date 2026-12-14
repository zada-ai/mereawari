<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Payer
 *
 * Which party pays the courier fee.
 */
enum CourierPayer: string
{
    case Sender = 'sender';
    case Recipient = 'recipient';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
