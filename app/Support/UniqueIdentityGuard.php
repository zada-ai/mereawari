<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Prevents duplicate CNIC, Vehicle Number (car_number), and Vehicle Registration Number
 * across active drivers, users, and owners — ignoring dashes, spaces, and case differences.
 */
class UniqueIdentityGuard
{
    public static function normalize(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        return strtoupper(preg_replace('/[\s\-_]+/', '', trim($value)) ?? '');
    }

    /**
     * Check if a vehicle number (car_number) is already registered to another active driver.
     */
    public static function carNumberExists(?string $carNumber, ?int $ignoreDriverId = null): bool
    {
        $norm = self::normalize($carNumber);
        if ($norm === '') {
            return false;
        }

        $q = DB::table('drivers')
            ->whereNull('deleted_at')
            ->whereNotNull('car_number')
            ->whereRaw("REPLACE(REPLACE(REPLACE(UPPER(car_number), '-', ''), ' ', ''), '_', '') = ?", [$norm]);

        if ($ignoreDriverId !== null) {
            $q->where('id', '!=', $ignoreDriverId);
        }

        return $q->exists();
    }

    /**
     * Check if a document identify_number (CNIC / Vehicle Registration / License) is already used
     * on another record in driver_documents, user_documents, or owner_documents.
     */
    public static function identifyNumberExists(
        string $table,
        ?string $identifyNumber,
        ?int $ignoreDocId = null
    ): bool {
        $norm = self::normalize($identifyNumber);
        if ($norm === '') {
            return false;
        }

        $q = DB::table($table)
            ->whereNotNull('identify_number')
            ->whereRaw("REPLACE(REPLACE(REPLACE(UPPER(identify_number), '-', ''), ' ', ''), '_', '') = ?", [$norm]);

        if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        if ($ignoreDocId !== null) {
            $q->where('id', '!=', $ignoreDocId);
        }

        return $q->exists();
    }
}
