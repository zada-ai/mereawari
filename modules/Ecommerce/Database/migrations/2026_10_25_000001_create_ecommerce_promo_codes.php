<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecommerce_promo_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            // A line of text for the seller page's "Offers" badge, e.g. "10% off above 500".
            $table->string('title', 120)->nullable();
            $table->string('type')->default('percentage'); // percentage | flat
            $table->decimal('value', 12, 2)->default(0);
            $table->decimal('min_order_value', 12, 2)->default(0);
            $table->decimal('max_discount_amount', 12, 2)->nullable();
            $table->unsignedInteger('total_uses_limit')->nullable();
            $table->unsignedInteger('per_user_limit')->default(1);
            // Empty = valid at every seller; set = only that seller's items.
            $table->unsignedBigInteger('ecommerce_store_id')->nullable();
            $table->foreign('ecommerce_store_id', 'ecpc_store_fk')->references('id')->on('ecommerce_stores')->nullOnDelete();
            $table->string('discount_target')->default('order'); // order | items
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('active')->default(true);
            // Show on the seller's page / card as an offer (only for a seller's own code).
            $table->boolean('show_as_offer')->default(false);
            $table->boolean('created_by_seller')->default(false);
            $table->timestamps();

            $table->index(['active', 'starts_at', 'ends_at'], 'ecommerce_promo_active_idx');
        });

        Schema::create('ecommerce_promo_code_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_promo_code_id');
            $table->unsignedBigInteger('ecommerce_product_id');
            $table->foreign('ecommerce_promo_code_id', 'ecpcp_promo_fk')->references('id')->on('ecommerce_promo_codes')->cascadeOnDelete();
            $table->foreign('ecommerce_product_id', 'ecpcp_product_fk')->references('id')->on('ecommerce_products')->cascadeOnDelete();
            $table->unique(['ecommerce_promo_code_id', 'ecommerce_product_id'], 'ecommerce_promo_products_uq');
        });

        Schema::create('ecommerce_promo_code_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_promo_code_id');
            $table->unsignedBigInteger('ecommerce_category_id');
            $table->foreign('ecommerce_promo_code_id', 'ecpcc_promo_fk')->references('id')->on('ecommerce_promo_codes')->cascadeOnDelete();
            $table->foreign('ecommerce_category_id', 'ecpcc_category_fk')->references('id')->on('ecommerce_categories')->cascadeOnDelete();
            $table->unique(['ecommerce_promo_code_id', 'ecommerce_category_id'], 'ecommerce_promo_categories_uq');
        });

        Schema::create('ecommerce_promo_code_usages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_promo_code_id');
            $table->foreign('ecommerce_promo_code_id', 'ecpcu_promo_fk')->references('id')->on('ecommerce_promo_codes')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->uuid('ecommerce_order_id')->unique();
            $table->decimal('discount_applied', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['ecommerce_promo_code_id', 'user_id'], 'ecommerce_promo_usage_user_idx');
        });

        Schema::table('ecommerce_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('promo_code_id')->nullable();
            $table->string('promo_code')->nullable();
        });
        Schema::table('ecommerce_sub_orders', function (Blueprint $table) {
            // The promo discount on this seller's share. The seller bears it (as in Food): commission stays on the full price.
            $table->decimal('discount_total', 10, 2)->default(0)->after('platform_fee');
        });
        Schema::table('ecommerce_sub_order_items', function (Blueprint $table) {
            $table->decimal('discount_amount', 10, 2)->default(0);
        });
        Schema::table('ecommerce_return_items', function (Blueprint $table) {
            $table->decimal('discount_amount', 10, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('ecommerce_return_items', fn (Blueprint $t) => $t->dropColumn('discount_amount'));
        Schema::table('ecommerce_sub_order_items', fn (Blueprint $t) => $t->dropColumn('discount_amount'));
        Schema::table('ecommerce_sub_orders', fn (Blueprint $t) => $t->dropColumn('discount_total'));
        Schema::table('ecommerce_orders', fn (Blueprint $t) => $t->dropColumn(['promo_code_id', 'promo_code']));
        Schema::dropIfExists('ecommerce_promo_code_usages');
        Schema::dropIfExists('ecommerce_promo_code_categories');
        Schema::dropIfExists('ecommerce_promo_code_products');
        Schema::dropIfExists('ecommerce_promo_codes');
    }
};
