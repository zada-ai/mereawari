<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add discount_target column to food_promo_codes.
        Schema::table('food_promo_codes', function (Blueprint $table) {
            if (! Schema::hasColumn('food_promo_codes', 'discount_target')) {
                $table->string('discount_target')->default('order')->after('store_id');
                // 'order'  → discount applies to the whole order subtotal
                // 'items'  → discount applies only to the matched item lines
            }
        });

        // Pivot: promo code ↔ specific menu items.
        if (! Schema::hasTable('food_promo_code_items')) {
            Schema::create('food_promo_code_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('promo_code_id')->constrained('food_promo_codes')->cascadeOnDelete();
                $table->foreignId('food_menu_item_id')->constrained('food_menu_items')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['promo_code_id', 'food_menu_item_id'], 'promo_items_unique');
            });
        }

        // Pivot: promo code ↔ whole menu categories.
        if (! Schema::hasTable('food_promo_code_categories')) {
            Schema::create('food_promo_code_categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('promo_code_id')->constrained('food_promo_codes')->cascadeOnDelete();
                $table->foreignId('food_menu_category_id')->constrained('food_menu_categories')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['promo_code_id', 'food_menu_category_id'], 'promo_categories_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_promo_code_categories');
        Schema::dropIfExists('food_promo_code_items');

        Schema::table('food_promo_codes', function (Blueprint $table) {
            if (Schema::hasColumn('food_promo_codes', 'discount_target')) {
                $table->dropColumn('discount_target');
            }
        });
    }
};
