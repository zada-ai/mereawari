<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('food_orders') && ! Schema::hasColumn('food_orders', 'request_id')) {
            Schema::table('food_orders', function (Blueprint $table) {
                $table->uuid('request_id')->nullable()->after('food_store_id');
                $table->foreign('request_id')->references('id')->on('requests')->nullOnDelete();
            });
        }

        if (Schema::hasTable('requests') && ! Schema::hasColumn('requests', 'food_order_id')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->uuid('food_order_id')->nullable();
                $table->foreign('food_order_id')->references('id')->on('food_orders')->nullOnDelete();
            });
        }

        if (Schema::hasTable('drivers') && ! Schema::hasColumn('drivers', 'accepts_food_delivery')) {
            Schema::table('drivers', function (Blueprint $table) {
                $table->boolean('accepts_food_delivery')->default(false)->after('transport_type');
            });
        }

        if (! Schema::hasTable('food_delivery_vehicle_types')) {
            Schema::create('food_delivery_vehicle_types', function (Blueprint $table) {
                $table->id();
                $table->uuid('vehicle_type_id')->unique();
                $table->timestamps();

                $table->foreign('vehicle_type_id')->references('id')->on('vehicle_types')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_delivery_vehicle_types');

        if (Schema::hasTable('drivers') && Schema::hasColumn('drivers', 'accepts_food_delivery')) {
            Schema::table('drivers', function (Blueprint $table) {
                $table->dropColumn('accepts_food_delivery');
            });
        }

        if (Schema::hasTable('requests') && Schema::hasColumn('requests', 'food_order_id')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->dropForeign(['food_order_id']);
                $table->dropColumn('food_order_id');
            });
        }

        if (Schema::hasTable('food_orders') && Schema::hasColumn('food_orders', 'request_id')) {
            Schema::table('food_orders', function (Blueprint $table) {
                $table->dropForeign(['request_id']);
                $table->dropColumn('request_id');
            });
        }
    }
};
