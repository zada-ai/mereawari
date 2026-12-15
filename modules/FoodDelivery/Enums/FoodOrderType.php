<?php

namespace Modules\FoodDelivery\Enums;

/**
 * @group Food-Enum-Order-Type
 *
 * Fulfillment mode for a food order (dine-in, takeaway, pickup, or delivery).
 */
enum FoodOrderType: string
{
    case DineIn = 'dine_in';
    case Takeaway = 'takeaway';
    case Pickup = 'pickup';
    case Delivery = 'delivery';

    /**
     * All backed enum string values.
     *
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

    /** Human-readable label for UI. */
    public function label(): string
    {
        return match ($this) {
            self::DineIn => 'Dine-in',
            self::Takeaway => 'Takeaway',
            self::Pickup => 'Pickup',
            self::Delivery => 'Delivery',
        };
    }

    /** Whether checkout should apply a delivery fee for this type. */
    public function chargesDeliveryFee(): bool
    {
        return $this === self::Delivery;
    }
}
