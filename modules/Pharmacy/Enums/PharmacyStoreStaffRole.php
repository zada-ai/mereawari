<?php

namespace Modules\Pharmacy\Enums;

/**
 * @group Pharmacy-Enum-Store-Staff-Role
 *
 * Portal roles for pharmacy store staff (area/branch managers and orders staff).
 */
enum PharmacyStoreStaffRole: string
{
    /** Manages multiple branches in a region. */
    case AreaManager = 'area_manager';
    /** Manages a single store branch. */
    case BranchManager = 'branch_manager';
    /** Handles day-to-day order operations for a branch. */
    case OrdersStaff = 'orders_staff';
    /** Licensed pharmacist — the only role (besides Owner) that can verify/reject prescriptions in the store portal. */
    case Pharmacist = 'pharmacist';

    /** Human-readable label for UI. */
    public function label(): string
    {
        return match ($this) {
            self::AreaManager => 'Area manager',
            self::BranchManager => 'Branch manager',
            self::OrdersStaff => 'Orders staff',
            self::Pharmacist => 'Pharmacist',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
