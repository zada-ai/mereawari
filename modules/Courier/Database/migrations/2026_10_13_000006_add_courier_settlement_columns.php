<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - courier_orders.settled_at: when driver earnings / cash liability were posted (null = pending,
 *   picked up by courier:settle-pending). Makes settlement retry-safe and auditable.
 * - driver_cash_ledger.courier_order_id: links shared cash-ledger rows to a courier job, same
 *   bolt-on Grocery and Pharmacy use.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_orders', 'settled_at')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->timestamp('settled_at')->nullable();
                $table->index(['status', 'settled_at'], 'courier_orders_settle_idx');
            });
        }

        if (Schema::hasTable('driver_cash_ledger') && ! Schema::hasColumn('driver_cash_ledger', 'courier_order_id')) {
            Schema::table('driver_cash_ledger', function (Blueprint $table) {
                $table->uuid('courier_order_id')->nullable();
                $table->index('courier_order_id', 'dcl_courier_order_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('driver_cash_ledger') && Schema::hasColumn('driver_cash_ledger', 'courier_order_id')) {
            Schema::table('driver_cash_ledger', function (Blueprint $table) {
                $table->dropIndex('dcl_courier_order_idx');
                $table->dropColumn('courier_order_id');
            });
        }

        if (Schema::hasColumn('courier_orders', 'settled_at')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->dropIndex('courier_orders_settle_idx');
                $table->dropColumn('settled_at');
            });
        }
    }
};
