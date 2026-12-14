<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_store_id')->index();
            $table->string('name');
            $table->string('image')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('pharmacy_store_id')->references('id')->on('pharmacy_stores')->cascadeOnDelete();
        });

        Schema::create('pharmacy_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_category_id')->index();
            $table->unsignedBigInteger('pharmacy_store_id')->index();
            $table->string('sku');
            $table->string('name');
            $table->string('generic_name')->nullable();
            $table->string('manufacturer')->nullable();
            $table->string('strength')->nullable();
            $table->string('dosage_form')->nullable();
            $table->string('pack_size')->nullable();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->string('unit_of_measure')->default('pcs');
            $table->decimal('unit_value', 10, 2)->default(1);
            $table->decimal('price', 10, 2);
            $table->decimal('discount_price', 10, 2)->nullable();
            $table->integer('stock_qty')->default(0);
            $table->boolean('requires_prescription')->default(false);
            $table->boolean('is_returnable')->default(false);
            $table->boolean('is_available')->default(true);
            $table->boolean('active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('pharmacy_category_id')->references('id')->on('pharmacy_categories')->cascadeOnDelete();
            $table->foreign('pharmacy_store_id')->references('id')->on('pharmacy_stores')->cascadeOnDelete();
            $table->unique(['pharmacy_store_id', 'sku']);
        });

        Schema::create('pharmacy_product_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pharmacy_product_id')->index();
            $table->string('attribute_name');
            $table->string('attribute_value');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('pharmacy_product_id')->references('id')->on('pharmacy_products')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_product_attributes');
        Schema::dropIfExists('pharmacy_products');
        Schema::dropIfExists('pharmacy_categories');
    }
};
