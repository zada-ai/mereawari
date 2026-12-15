<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add discount_target column to pharmacy_promo_codes.
        Schema::table('pharmacy_promo_codes', function (Blueprint $table) {
            if (! Schema::hasColumn('pharmacy_promo_codes', 'discount_target')) {
                $table->string('discount_target')->default('order')->after('store_id');
                // 'order'  → discount applies to the whole order subtotal
                // 'items'  → discount applies only to the matched item lines
            }
        });

        // Pivot: promo code ↔ specific products.
        if (! Schema::hasTable('pharmacy_promo_code_products')) {
            Schema::create('pharmacy_promo_code_products', function (Blueprint $table) {
                $table->id();
                $table->foreignId('promo_code_id')->constrained('pharmacy_promo_codes')->cascadeOnDelete();
                $table->foreignId('pharmacy_product_id')->constrained('pharmacy_products')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['promo_code_id', 'pharmacy_product_id'], 'pharmacy_promo_products_unique');
            });
        }

        // Pivot: promo code ↔ whole categories.
        if (! Schema::hasTable('pharmacy_promo_code_categories')) {
            Schema::create('pharmacy_promo_code_categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('promo_code_id')->constrained('pharmacy_promo_codes')->cascadeOnDelete();
                $table->foreignId('pharmacy_category_id')->constrained('pharmacy_categories')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['promo_code_id', 'pharmacy_category_id'], 'pharmacy_promo_categories_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_promo_code_categories');
        Schema::dropIfExists('pharmacy_promo_code_products');

        Schema::table('pharmacy_promo_codes', function (Blueprint $table) {
            if (Schema::hasColumn('pharmacy_promo_codes', 'discount_target')) {
                $table->dropColumn('discount_target');
            }
        });
    }
};
