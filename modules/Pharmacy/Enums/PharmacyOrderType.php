<?php

namespace Modules\Pharmacy\Enums;

/**
 * @group Pharmacy-Enum-Order-Type
 *
 * Fulfillment type for a pharmacy order. Unlike Food, there is no dine-in/takeaway.
 */
enum PharmacyOrderType: string
{
    case Delivery = 'delivery';
    case Pickup = 'pickup';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Order types available on store POS (counter) — no customer delivery.
     *
     * @return list<self>
     */
    public static function posCases(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $case) => $case !== self::Delivery
        ));
    }

    /**
     * @return list<string>
     */
    public static function posValues(): array
    {
        return array_map(static fn (self $case) => $case->value, self::posCases());
    }

    public function chargesDeliveryFee(): bool
    {
        return $this === self::Delivery;
    }

    public function label(): string
    {
        return match ($this) {
            self::Delivery => 'Delivery',
            self::Pickup => 'Pickup',
        };
    }
}
