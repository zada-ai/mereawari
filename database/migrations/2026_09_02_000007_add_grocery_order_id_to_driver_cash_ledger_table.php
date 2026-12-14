<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The driver cash ledger (moved to App\Models\Driver\Cod, formerly owned by the
 * FoodDelivery module) is shared across every delivery vertical — a driver has
 * one COD balance, not one per vertical. This adds the Grocery traceability
 * column alongside the existing food_order_id one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('driver_cash_ledger') && ! Schema::hasColumn('driver_cash_ledger', 'grocery_order_id')) {
            Schema::table('driver_cash_ledger', function (Blueprint $table) {
                $table->uuid('grocery_order_id')->nullable()->after('food_order_id');
                $table->index('grocery_order_id', 'dcl_grocery_order_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('driver_cash_ledger') && Schema::hasColumn('driver_cash_ledger', 'grocery_order_id')) {
            Schema::table('driver_cash_ledger', function (Blueprint $table) {
                $table->dropIndex('dcl_grocery_order_idx');
                $table->dropColumn('grocery_order_id');
            });
        }
    }
};
