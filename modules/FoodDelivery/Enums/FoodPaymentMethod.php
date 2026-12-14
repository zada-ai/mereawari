<?php

namespace Modules\FoodDelivery\Enums;

/**
 * @group Food-Enum-Payment-Method
 *
 * Customer payment method for a food order (cash, card, or UPI).
 */
enum FoodPaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case Upi = 'upi';

    /**
     * All backed enum string values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Human-readable label for UI. */
    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Card => 'Card',
            self::Upi => 'UPI',
        };
    }

    /** Legacy numeric payment option code used by existing payment integrations. */
    public function paymentOpt(): int
    {
        return match ($this) {
            self::Cash => 1,
            self::Card => 2,
            self::Upi => 3,
        };
    }
}
