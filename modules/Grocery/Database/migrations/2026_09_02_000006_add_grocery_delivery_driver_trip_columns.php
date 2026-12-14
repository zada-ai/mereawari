<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('grocery_orders') && ! Schema::hasColumn('grocery_orders', 'request_id')) {
            Schema::table('grocery_orders', function (Blueprint $table) {
                $table->foreign('request_id')->references('id')->on('requests')->nullOnDelete();
            });
        }

        if (Schema::hasTable('requests') && ! Schema::hasColumn('requests', 'grocery_order_id')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->uuid('grocery_order_id')->nullable();
                $table->foreign('grocery_order_id')->references('id')->on('grocery_orders')->nullOnDelete();
            });
        }

        if (Schema::hasTable('drivers') && ! Schema::hasColumn('drivers', 'accepts_grocery_delivery')) {
            Schema::table('drivers', function (Blueprint $table) {
                $table->boolean('accepts_grocery_delivery')->default(false)->after('accepts_food_delivery');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('drivers') && Schema::hasColumn('drivers', 'accepts_grocery_delivery')) {
            Schema::table('drivers', function (Blueprint $table) {
                $table->dropColumn('accepts_grocery_delivery');
            });
        }

        if (Schema::hasTable('requests') && Schema::hasColumn('requests', 'grocery_order_id')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->dropForeign(['grocery_order_id']);
                $table->dropColumn('grocery_order_id');
            });
        }

        if (Schema::hasTable('grocery_orders') && Schema::hasColumn('grocery_orders', 'request_id')) {
            Schema::table('grocery_orders', function (Blueprint $table) {
                $table->dropForeign(['request_id']);
            });
        }
    }
};
