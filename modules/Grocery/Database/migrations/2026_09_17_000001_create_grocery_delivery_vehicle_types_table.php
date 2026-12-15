<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Allowlist mapping of taxi vehicle types eligible for grocery delivery —
 * mirrors food_delivery_vehicle_types (Modules\FoodDelivery). Empty table =
 * every vehicle type allowed, matching GroceryDriverEligibilityService's
 * existing "no config = all types allowed" default.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('grocery_delivery_vehicle_types')) {
            Schema::create('grocery_delivery_vehicle_types', function (Blueprint $table) {
                $table->id();
                $table->uuid('vehicle_type_id')->unique();
                $table->timestamps();

                $table->foreign('vehicle_type_id')->references('id')->on('vehicle_types')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grocery_delivery_vehicle_types');
    }
};
