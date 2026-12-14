<?php

namespace Modules\FoodDelivery\Enums;

/**
 * @group Food-Enum-Store-Staff-Role
 *
 * Portal roles for restaurant staff (area/branch managers and orders staff).
 */
enum FoodStoreStaffRole: string
{
    /** Manages multiple branches in a region. */
    case AreaManager = 'area_manager';
    /** Manages a single store branch. */
    case BranchManager = 'branch_manager';
    /** Handles day-to-day order operations for a branch. */
    case OrdersStaff = 'orders_staff';

    /** Human-readable label for UI. */
    public function label(): string
    {
        return match ($this) {
            self::AreaManager => 'Area manager',
            self::BranchManager => 'Branch manager',
            self::OrdersStaff => 'Orders staff',
        };
    }

    /**
     * All backed enum string values.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
