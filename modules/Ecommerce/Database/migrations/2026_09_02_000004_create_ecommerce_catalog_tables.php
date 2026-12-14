<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Marketplace-wide categories: owned by the platform, not by a seller.
        Schema::create('ecommerce_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable()->index();
            $table->string('name');
            $table->string('image')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('active')->default(true);
            // Null = fall back to the global setting.
            $table->decimal('commission_percent', 5, 2)->nullable();
            $table->unsignedSmallInteger('return_window_days')->nullable();
            $table->boolean('is_returnable')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('parent_id', 'ecom_cat_parent_fk')->references('id')->on('ecommerce_categories')->nullOnDelete();
        });

        Schema::create('ecommerce_brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('logo')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ecommerce_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_store_id')->index();
            $table->unsignedBigInteger('ecommerce_category_id')->index();
            $table->unsignedBigInteger('ecommerce_brand_id')->nullable()->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            // draft = seller still editing, active = sellable, hidden = pulled by seller or admin.
            $table->string('status', 16)->default('draft')->index();
            $table->boolean('has_variants')->default(false);
            // Shipping inputs (Courier size tier is derived from these later).
            $table->unsignedInteger('weight_grams')->nullable();
            $table->decimal('length_cm', 8, 2)->nullable();
            $table->decimal('width_cm', 8, 2)->nullable();
            $table->decimal('height_cm', 8, 2)->nullable();
            // Null = inherit from category.
            $table->boolean('is_returnable')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('ecommerce_store_id', 'ecom_prod_store_fk')->references('id')->on('ecommerce_stores')->cascadeOnDelete();
            $table->foreign('ecommerce_category_id', 'ecom_prod_cat_fk')->references('id')->on('ecommerce_categories')->restrictOnDelete();
            $table->foreign('ecommerce_brand_id', 'ecom_prod_brand_fk')->references('id')->on('ecommerce_brands')->nullOnDelete();
        });

        // Specs shown on the product page (not used for variant selection).
        Schema::create('ecommerce_product_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_product_id')->index();
            $table->string('attribute_name');
            $table->string('attribute_value');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('ecommerce_product_id', 'ecom_attr_prod_fk')->references('id')->on('ecommerce_products')->cascadeOnDelete();
        });

        // Variant axes, e.g. "Size" and "Colour".
        Schema::create('ecommerce_product_options', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_product_id')->index();
            $table->string('name', 60);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('ecommerce_product_id', 'ecom_opt_prod_fk')->references('id')->on('ecommerce_products')->cascadeOnDelete();
        });

        Schema::create('ecommerce_product_option_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_product_option_id');
            $table->index('ecommerce_product_option_id', 'ecom_optval_opt_idx');
            $table->string('value', 60);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('ecommerce_product_option_id', 'ecom_optval_opt_fk')->references('id')->on('ecommerce_product_options')->cascadeOnDelete();
        });

        // A sellable SKU. A simple product has exactly one variant with no option values.
        Schema::create('ecommerce_product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_product_id')->index();
            // Denormalised so the SKU can be unique per seller.
            $table->unsignedBigInteger('ecommerce_store_id')->index();
            $table->string('sku', 100);
            // Sorted option-value ids joined by "-" ("" for a simple product); detects duplicate combos.
            $table->string('options_key', 191)->default('');
            $table->decimal('price', 10, 2);
            $table->decimal('compare_at_price', 10, 2)->nullable();
            $table->integer('stock_qty')->default(0);
            $table->integer('reserved_qty')->default(0);
            $table->unsignedInteger('weight_grams')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('ecommerce_product_id', 'ecom_var_prod_fk')->references('id')->on('ecommerce_products')->cascadeOnDelete();
            $table->foreign('ecommerce_store_id', 'ecom_var_store_fk')->references('id')->on('ecommerce_stores')->cascadeOnDelete();
            $table->unique(['ecommerce_store_id', 'sku'], 'ecom_var_store_sku_uq');
            $table->index(['ecommerce_product_id', 'options_key'], 'ecom_var_prod_key_idx');
        });

        Schema::create('ecommerce_variant_option_values', function (Blueprint $table) {
            $table->unsignedBigInteger('ecommerce_product_variant_id');
            $table->unsignedBigInteger('ecommerce_product_option_value_id');

            $table->primary(['ecommerce_product_variant_id', 'ecommerce_product_option_value_id'], 'ecom_varopt_pk');
            $table->foreign('ecommerce_product_variant_id', 'ecom_varopt_var_fk')->references('id')->on('ecommerce_product_variants')->cascadeOnDelete();
            $table->foreign('ecommerce_product_option_value_id', 'ecom_varopt_val_fk')->references('id')->on('ecommerce_product_option_values')->cascadeOnDelete();
        });

        // Gallery. variant_id null = shown for the whole product.
        Schema::create('ecommerce_product_images', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_product_id')->index();
            $table->unsignedBigInteger('ecommerce_product_variant_id')->nullable()->index();
            $table->string('path');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('ecommerce_product_id', 'ecom_img_prod_fk')->references('id')->on('ecommerce_products')->cascadeOnDelete();
            $table->foreign('ecommerce_product_variant_id', 'ecom_img_var_fk')->references('id')->on('ecommerce_product_variants')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_product_images');
        Schema::dropIfExists('ecommerce_variant_option_values');
        Schema::dropIfExists('ecommerce_product_variants');
        Schema::dropIfExists('ecommerce_product_option_values');
        Schema::dropIfExists('ecommerce_product_options');
        Schema::dropIfExists('ecommerce_product_attributes');
        Schema::dropIfExists('ecommerce_products');
        Schema::dropIfExists('ecommerce_brands');
        Schema::dropIfExists('ecommerce_categories');
    }
};
