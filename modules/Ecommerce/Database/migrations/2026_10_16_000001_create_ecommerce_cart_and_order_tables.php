<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecommerce_carts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->timestamps();
        });

        // One row per variant per cart; lines from many sellers live in the same cart.
        Schema::create('ecommerce_cart_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_cart_id');
            $table->unsignedBigInteger('ecommerce_product_variant_id');
            $table->unsignedBigInteger('ecommerce_store_id')->index();
            $table->unsignedSmallInteger('quantity');
            // Price when the line was added/refreshed; only used to warn "price changed".
            $table->decimal('unit_price_snapshot', 10, 2);
            $table->timestamps();

            $table->foreign('ecommerce_cart_id', 'ecom_ci_cart_fk')->references('id')->on('ecommerce_carts')->cascadeOnDelete();
            $table->foreign('ecommerce_product_variant_id', 'ecom_ci_var_fk')->references('id')->on('ecommerce_product_variants')->cascadeOnDelete();
            $table->unique(['ecommerce_cart_id', 'ecommerce_product_variant_id'], 'ecom_ci_cart_var_uq');
        });

        // Parent order: the customer pays once. Status lives on the sub-orders.
        Schema::create('ecommerce_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('order_no', 32)->unique();
            $table->unsignedInteger('user_id')->index();
            $table->string('client_token', 64)->nullable();

            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('delivery_address', 500);
            $table->decimal('delivery_latitude', 10, 7)->nullable();
            $table->decimal('delivery_longitude', 10, 7)->nullable();
            $table->uuid('zone_id')->nullable();

            $table->string('payment_method', 16); // cod | wallet
            $table->boolean('is_paid')->default(false);
            $table->string('currency_code', 8)->nullable();

            $table->decimal('items_total', 12, 2)->default(0);
            $table->decimal('shipping_total', 12, 2)->default(0);
            $table->decimal('handling_total', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->decimal('refunded_total', 12, 2)->default(0);

            $table->timestamp('placed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'client_token'], 'ecom_ord_user_token_uq');
        });

        // One per seller in the order: fulfilled, shipped, returned and paid out independently.
        Schema::create('ecommerce_sub_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('ecommerce_order_id');
            $table->unsignedBigInteger('ecommerce_store_id')->index();
            $table->string('sub_order_no', 40)->unique();
            $table->string('status', 24)->index();

            $table->decimal('items_total', 12, 2)->default(0);
            $table->decimal('shipping_fee', 10, 2)->default(0);
            $table->boolean('free_shipping_applied')->default(false);
            $table->decimal('handling_fee', 10, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);

            // Snapshotted at placement so later rate changes never touch an existing order.
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->decimal('seller_net', 12, 2)->default(0);

            $table->unsignedBigInteger('courier_size_tier_id')->nullable();
            $table->unsignedInteger('parcel_weight_grams')->nullable();
            $table->string('delivery_code', 8)->nullable();

            $table->timestamp('seller_confirm_by')->nullable()->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('packed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->string('cancelled_by', 16)->nullable(); // customer | seller | system | admin
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->timestamps();

            $table->foreign('ecommerce_order_id', 'ecom_sub_order_fk')->references('id')->on('ecommerce_orders')->cascadeOnDelete();
            $table->foreign('ecommerce_store_id', 'ecom_sub_store_fk')->references('id')->on('ecommerce_stores')->restrictOnDelete();
            $table->index(['ecommerce_order_id', 'status'], 'ecom_sub_order_status_idx');
        });

        // Frozen copy of what was bought (names, option label, price, rules), independent of later edits.
        Schema::create('ecommerce_sub_order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_sub_order_id')->index();
            $table->unsignedBigInteger('ecommerce_product_variant_id')->nullable()->index();
            $table->unsignedBigInteger('ecommerce_product_id')->nullable();
            $table->unsignedBigInteger('ecommerce_category_id')->nullable();

            $table->string('product_name');
            $table->string('variant_label')->nullable();
            $table->string('sku', 100);
            $table->string('image')->nullable();

            $table->decimal('unit_price', 10, 2);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('tax_amount', 10, 2)->default(0);
            $table->decimal('line_total', 12, 2);

            $table->decimal('commission_percent', 5, 2)->default(0);
            $table->boolean('is_returnable')->default(true);
            $table->unsignedSmallInteger('return_window_days')->default(0);
            $table->unsignedInteger('weight_grams')->nullable();
            $table->timestamps();

            $table->foreign('ecommerce_sub_order_id', 'ecom_soi_sub_fk')->references('id')->on('ecommerce_sub_orders')->cascadeOnDelete();
        });

        // Timeline per sub-order: feeds customer tracking and the seller's history.
        Schema::create('ecommerce_order_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('ecommerce_order_id')->index();
            $table->unsignedBigInteger('ecommerce_sub_order_id')->nullable()->index();
            $table->string('type', 40);
            $table->string('actor', 16)->nullable(); // customer | seller | system | admin
            $table->string('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('ecommerce_order_id', 'ecom_evt_order_fk')->references('id')->on('ecommerce_orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_order_events');
        Schema::dropIfExists('ecommerce_sub_order_items');
        Schema::dropIfExists('ecommerce_sub_orders');
        Schema::dropIfExists('ecommerce_orders');
        Schema::dropIfExists('ecommerce_cart_items');
        Schema::dropIfExists('ecommerce_carts');
    }
};
