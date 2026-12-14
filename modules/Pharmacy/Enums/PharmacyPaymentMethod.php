<?php

namespace Modules\Pharmacy\Enums;

/**
 * @group Pharmacy-Enum-Payment-Method
 *
 * Cash-on-delivery, wallet, and online gateway (card/UPI via the platform's shared
 * multi-gateway PaymentRequest system) payment options.
 */
enum PharmacyPaymentMethod: string
{
    case Cash = 'cash';
    case Wallet = 'wallet';
    case Online = 'online';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Legacy int code, kept for parity with the platform's older payment_opt convention (used on the core Request trip row). */
    public function paymentOpt(): int
    {
        return match ($this) {
            self::Cash => 1,
            self::Wallet => 2,
            self::Online => 0,
        };
    }
}
