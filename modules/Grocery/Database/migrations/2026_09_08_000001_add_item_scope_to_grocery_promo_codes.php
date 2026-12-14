<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add discount_target column to grocery_promo_codes.
        Schema::table('grocery_promo_codes', function (Blueprint $table) {
            if (! Schema::hasColumn('grocery_promo_codes', 'discount_target')) {
                $table->string('discount_target')->default('order')->after('store_id');
                // 'order'  → discount applies to the whole order subtotal
                // 'items'  → discount applies only to the matched item lines
            }
        });

        // Pivot: promo code ↔ specific products.
        if (! Schema::hasTable('grocery_promo_code_products')) {
            Schema::create('grocery_promo_code_products', function (Blueprint $table) {
                $table->id();
                $table->foreignId('promo_code_id')->constrained('grocery_promo_codes')->cascadeOnDelete();
                $table->foreignId('grocery_product_id')->constrained('grocery_products')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['promo_code_id', 'grocery_product_id'], 'grocery_promo_products_unique');
            });
        }

        // Pivot: promo code ↔ whole categories.
        if (! Schema::hasTable('grocery_promo_code_categories')) {
            Schema::create('grocery_promo_code_categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('promo_code_id')->constrained('grocery_promo_codes')->cascadeOnDelete();
                $table->foreignId('grocery_category_id')->constrained('grocery_categories')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['promo_code_id', 'grocery_category_id'], 'grocery_promo_categories_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grocery_promo_code_categories');
        Schema::dropIfExists('grocery_promo_code_products');

        Schema::table('grocery_promo_codes', function (Blueprint $table) {
            if (Schema::hasColumn('grocery_promo_codes', 'discount_target')) {
                $table->dropColumn('discount_target');
            }
        });
    }
};
