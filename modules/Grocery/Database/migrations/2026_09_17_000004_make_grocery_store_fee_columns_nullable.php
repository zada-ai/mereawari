<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * grocery_stores.minimum_order_value/delivery_fee_flat were created NOT NULL
 * with defaults, but GroceryStore::resolvedMinimumOrderValue() and
 * GroceryPricingService::resolveDeliveryFee() both treat an empty value as
 * "fall back to the module's global setting" — the same nullable design Food's
 * own food_stores table uses for these two columns. Widening them here so a
 * cleared form field doesn't hit the same NOT NULL violation admin_commission did.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('grocery_stores') || $this->isNullable('grocery_stores', 'minimum_order_value')) {
            return;
        }

        DB::statement('ALTER TABLE grocery_stores MODIFY minimum_order_value DECIMAL(10, 2) NULL');
        DB::statement('ALTER TABLE grocery_stores MODIFY delivery_fee_flat DECIMAL(10, 2) NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('grocery_stores') || ! $this->isNullable('grocery_stores', 'minimum_order_value')) {
            return;
        }

        DB::table('grocery_stores')->whereNull('minimum_order_value')->update(['minimum_order_value' => 0]);
        DB::table('grocery_stores')->whereNull('delivery_fee_flat')->update(['delivery_fee_flat' => 0]);

        DB::statement('ALTER TABLE grocery_stores MODIFY minimum_order_value DECIMAL(10, 2) NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE grocery_stores MODIFY delivery_fee_flat DECIMAL(10, 2) NOT NULL DEFAULT 0');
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
