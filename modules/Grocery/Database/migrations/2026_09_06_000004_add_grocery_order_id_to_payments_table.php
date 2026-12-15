<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'grocery_order_id')) {
                $table->uuid('grocery_order_id')->nullable()->after('food_order_id');
                $table->index(['user_id', 'grocery_order_id', 'status'], 'payments_user_grocery_order_status_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'grocery_order_id')) {
                $table->dropIndex('payments_user_grocery_order_status_index');
                $table->dropColumn('grocery_order_id');
            }
        });
    }
};
