<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The driver cash ledger (App\Models\Driver\Cod, shared across every delivery
 * vertical) already carries a food_order_id and grocery_order_id traceability
 * column. This adds the Pharmacy one alongside them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('driver_cash_ledger') && ! Schema::hasColumn('driver_cash_ledger', 'pharmacy_order_id')) {
            Schema::table('driver_cash_ledger', function (Blueprint $table) {
                $table->uuid('pharmacy_order_id')->nullable()->after('grocery_order_id');
                $table->index('pharmacy_order_id', 'dcl_pharmacy_order_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('driver_cash_ledger') && Schema::hasColumn('driver_cash_ledger', 'pharmacy_order_id')) {
            Schema::table('driver_cash_ledger', function (Blueprint $table) {
                $table->dropIndex('dcl_pharmacy_order_idx');
                $table->dropColumn('pharmacy_order_id');
            });
        }
    }
};
