<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'food_order_id')) {
                $table->uuid('food_order_id')->nullable()->after('request_id');
                $table->index(['user_id', 'food_order_id', 'status'], 'payments_user_food_order_status_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'food_order_id')) {
                $table->dropIndex('payments_user_food_order_status_index');
                $table->dropColumn('food_order_id');
            }
        });
    }
};
