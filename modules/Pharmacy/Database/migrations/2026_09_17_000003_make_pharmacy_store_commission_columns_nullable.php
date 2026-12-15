<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * pharmacy_stores.admin_commission/commission_type were created NOT NULL with
 * defaults, but StoreController::validateStore() deliberately writes null for
 * both when the admin leaves them blank (StoreEarningsService then falls back
 * to the module's global commission setting) — the exact nullable design Food's
 * own food_stores table uses. Widen these to match, so store creation stops
 * failing with a NOT NULL constraint violation.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pharmacy_stores') || $this->isNullable('pharmacy_stores', 'admin_commission')) {
            return;
        }

        DB::statement('ALTER TABLE pharmacy_stores MODIFY admin_commission DECIMAL(10, 2) NULL');
        DB::statement('ALTER TABLE pharmacy_stores MODIFY commission_type VARCHAR(255) NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('pharmacy_stores') || ! $this->isNullable('pharmacy_stores', 'admin_commission')) {
            return;
        }

        DB::table('pharmacy_stores')->whereNull('admin_commission')->update(['admin_commission' => 0]);
        DB::table('pharmacy_stores')->whereNull('commission_type')->update(['commission_type' => 'percentage']);

        DB::statement("ALTER TABLE pharmacy_stores MODIFY admin_commission DECIMAL(10, 2) NOT NULL DEFAULT 0");
        DB::statement("ALTER TABLE pharmacy_stores MODIFY commission_type VARCHAR(255) NOT NULL DEFAULT 'percentage'");
    }

    private function isNullable(string $table, string $column): bool
    {
        $row = DB::selectOne(
            'SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        return $row && strtoupper($row->IS_NULLABLE) === 'YES';
    }
};
