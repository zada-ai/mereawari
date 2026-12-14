<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Online (gateway) payments are recorded in the shared `payments` table. Like food, grocery, pharmacy
        // and ecommerce, courier jobs get their own link column so a payment can be settled onto its job.
        if (Schema::hasTable('payments') && ! Schema::hasColumn('payments', 'courier_order_id')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->uuid('courier_order_id')->nullable()->after('food_order_id');
                $table->index(['user_id', 'courier_order_id', 'status'], 'payments_user_courier_order_status_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payments') && Schema::hasColumn('payments', 'courier_order_id')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropIndex('payments_user_courier_order_status_index');
                $table->dropColumn('courier_order_id');
            });
        }
    }
};
