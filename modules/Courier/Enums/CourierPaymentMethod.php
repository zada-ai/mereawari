<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Payment-Method
 *
 * How the courier fee is paid.
 */
enum CourierPaymentMethod: string
{
    case Cash = 'cash';
    case Wallet = 'wallet';
    case Card = 'card';
    case Online = 'online';
    /** The booking module already took the customer's money (marketplace orders); Courier charges nobody. */
    case PlatformFunded = 'platform_funded';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
