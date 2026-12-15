<?php

namespace Modules\FoodDelivery\Enums;

/**
 * @group Food-Enum-Order-Channel
 *
 * Where the order was created: customer online flow or in-store POS.
 */
enum FoodOrderChannel: string
{
    case Online = 'online';
    case Pos = 'pos';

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
            self::Online => 'Online',
            self::Pos => 'POS',
        };
    }
}
