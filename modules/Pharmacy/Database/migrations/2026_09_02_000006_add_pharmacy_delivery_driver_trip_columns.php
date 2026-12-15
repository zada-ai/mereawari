<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pharmacy_orders') && ! Schema::hasColumn('pharmacy_orders', 'request_id')) {
            Schema::table('pharmacy_orders', function (Blueprint $table) {
                $table->foreign('request_id')->references('id')->on('requests')->nullOnDelete();
            });
        }

        if (Schema::hasTable('requests') && ! Schema::hasColumn('requests', 'pharmacy_order_id')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->uuid('pharmacy_order_id')->nullable();
                $table->foreign('pharmacy_order_id')->references('id')->on('pharmacy_orders')->nullOnDelete();
            });
        }

        if (Schema::hasTable('drivers') && ! Schema::hasColumn('drivers', 'accepts_pharmacy_delivery')) {
            Schema::table('drivers', function (Blueprint $table) {
                $table->boolean('accepts_pharmacy_delivery')->default(false)->after('accepts_food_delivery');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('drivers') && Schema::hasColumn('drivers', 'accepts_pharmacy_delivery')) {
            Schema::table('drivers', function (Blueprint $table) {
                $table->dropColumn('accepts_pharmacy_delivery');
            });
        }

        if (Schema::hasTable('requests') && Schema::hasColumn('requests', 'pharmacy_order_id')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->dropForeign(['pharmacy_order_id']);
                $table->dropColumn('pharmacy_order_id');
            });
        }

        if (Schema::hasTable('pharmacy_orders') && Schema::hasColumn('pharmacy_orders', 'request_id')) {
            Schema::table('pharmacy_orders', function (Blueprint $table) {
                $table->dropForeign(['request_id']);
            });
        }
    }
};
