<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Proof-Type
 *
 * Kinds of proof of delivery a stop can require.
 */
enum CourierProofType: string
{
    case Photo = 'photo';
    case Otp = 'otp';
    case Signature = 'signature';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
