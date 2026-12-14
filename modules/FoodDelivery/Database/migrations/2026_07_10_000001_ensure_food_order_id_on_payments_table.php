<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ensures payments.food_order_id exists for online food checkout.
 * Safe to run even if database/migrations/2026_06_22_000001_* already ran.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payments')) {
            return;
        }

        if (! Schema::hasColumn('payments', 'food_order_id')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->uuid('food_order_id')->nullable()->after('request_id');
            });
        }

        if (! Schema::hasColumn('payments', 'food_order_id')) {
            return;
        }

        $indexName = 'payments_user_food_order_status_index';
        $indexes = DB::select('SHOW INDEX FROM payments WHERE Key_name = ?', [$indexName]);

        if (empty($indexes)) {
            Schema::table('payments', function (Blueprint $table) use ($indexName) {
                $table->index(['user_id', 'food_order_id', 'status'], $indexName);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('payments') || ! Schema::hasColumn('payments', 'food_order_id')) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            try {
                $table->dropIndex('payments_user_food_order_status_index');
            } catch (\Throwable $e) {
                // Index may not exist.
            }
            $table->dropColumn('food_order_id');
        });
    }
};
