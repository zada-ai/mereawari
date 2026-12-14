<?php

namespace Modules\Pharmacy\Enums;

/**
 * @group Pharmacy-Enum-Order-Channel
 */
enum PharmacyOrderChannel: string
{
    case Online = 'online';
    case Pos = 'pos';

    /**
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
