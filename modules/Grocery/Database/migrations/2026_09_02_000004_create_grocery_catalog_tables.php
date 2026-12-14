<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grocery_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grocery_store_id')->index();
            $table->string('name');
            $table->string('image')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('grocery_store_id')->references('id')->on('grocery_stores')->cascadeOnDelete();
        });

        Schema::create('grocery_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grocery_category_id')->index();
            $table->unsignedBigInteger('grocery_store_id')->index();
            $table->string('sku');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->string('unit_of_measure')->default('pcs');
            $table->decimal('unit_value', 10, 2)->default(1);
            $table->decimal('price', 10, 2);
            $table->decimal('discount_price', 10, 2)->nullable();
            $table->integer('stock_qty')->default(0);
            $table->boolean('is_returnable')->default(false);
            $table->boolean('is_available')->default(true);
            $table->boolean('active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('grocery_category_id')->references('id')->on('grocery_categories')->cascadeOnDelete();
            $table->foreign('grocery_store_id')->references('id')->on('grocery_stores')->cascadeOnDelete();
            $table->unique(['grocery_store_id', 'sku']);
        });

        Schema::create('grocery_product_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grocery_product_id')->index();
            $table->string('attribute_name');
            $table->string('attribute_value');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('grocery_product_id')->references('id')->on('grocery_products')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grocery_product_attributes');
        Schema::dropIfExists('grocery_products');
        Schema::dropIfExists('grocery_categories');
    }
};
