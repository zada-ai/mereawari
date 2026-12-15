<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('user_id');
            $table->foreignId('pharmacy_store_id');
            $table->uuid('request_id')->nullable();

            $table->string('order_no')->unique();
            $table->string('customer_name')->nullable();
            $table->string('customer_mobile')->nullable();
            $table->unsignedInteger('placed_by_user_id')->nullable();

            $table->string('status')->default('placed');
            $table->string('type')->default('delivery');
            $table->string('channel')->default('online');

            $table->decimal('delivery_lat', 10, 7)->nullable();
            $table->decimal('delivery_lng', 10, 7)->nullable();
            $table->text('delivery_address')->nullable();

            $table->decimal('base_price', 12, 2)->default(0);
            $table->decimal('total_price', 12, 2)->default(0);
            $table->decimal('delivery_fee', 12, 2)->default(0);
            $table->decimal('service_tax', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->string('discount_type')->nullable();
            $table->decimal('convenience_fee', 12, 2)->default(0);
            $table->string('convenience_fee_type')->nullable();
            $table->decimal('cancellation_fee', 12, 2)->default(0);
            $table->decimal('store_price', 12, 2)->default(0);
            $table->decimal('admin_commission_amount', 12, 2)->default(0);
            $table->decimal('promo_discount_amount', 12, 2)->default(0);
            $table->decimal('store_net_amount', 12, 2)->default(0);
            $table->decimal('delivery_fee_platform_amount', 12, 2)->default(0);
            $table->decimal('delivery_fee_driver_amount', 12, 2)->default(0);

            $table->string('payment_method')->default('cash');
            $table->boolean('is_paid')->default(false);
            $table->string('refund_status')->nullable();
            $table->timestamp('refunded_at')->nullable();

            $table->string('otp', 10)->nullable();

            $table->boolean('is_payout')->default(false);
            $table->foreignId('pharmacy_store_payout_id')->nullable();
            $table->timestamp('settlement_finalized_at')->nullable();

            $table->uuid('promo_id')->nullable();

            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_stage')->nullable();
            $table->string('cancellation_reason_code')->nullable();

            $table->boolean('user_rated')->default(false);
            $table->timestamp('rated_at')->nullable();

            $table->unsignedInteger('driver_search_attempts')->default(0);
            $table->timestamp('driver_search_exhausted_at')->nullable();
            $table->json('skipped_driver_ids')->nullable();

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('user_id', 'pharmacy_orders_user_fk')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('pharmacy_store_id', 'pharmacy_orders_store_fk')
                ->references('id')->on('pharmacy_stores')->restrictOnDelete();

            $table->index(['user_id', 'status'], 'pharmacy_orders_user_status_idx');
            $table->index(['pharmacy_store_id', 'status'], 'pharmacy_orders_store_status_idx');
        });

        Schema::create('pharmacy_order_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('pharmacy_order_id');
            $table->foreignId('pharmacy_product_id');
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('base_price', 12, 2)->default(0);
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->string('discount_type')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();

            $table->foreign('pharmacy_order_id', 'pharmacy_ord_items_order_fk')
                ->references('id')->on('pharmacy_orders')->cascadeOnDelete();
            $table->foreign('pharmacy_product_id', 'pharmacy_ord_items_product_fk')
                ->references('id')->on('pharmacy_products')->restrictOnDelete();
        });

        Schema::create('pharmacy_carts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->foreignId('pharmacy_store_id');
            $table->timestamps();

            $table->foreign('user_id', 'pharmacy_carts_user_fk')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('pharmacy_store_id', 'pharmacy_carts_store_fk')
                ->references('id')->on('pharmacy_stores')->cascadeOnDelete();
        });

        Schema::create('pharmacy_cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_cart_id');
            $table->foreignId('pharmacy_product_id');
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();

            $table->foreign('pharmacy_cart_id', 'pharmacy_cart_items_cart_fk')
                ->references('id')->on('pharmacy_carts')->cascadeOnDelete();
            $table->foreign('pharmacy_product_id', 'pharmacy_cart_items_product_fk')
                ->references('id')->on('pharmacy_products')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_cart_items');
        Schema::dropIfExists('pharmacy_carts');
        Schema::dropIfExists('pharmacy_order_items');
        Schema::dropIfExists('pharmacy_orders');
    }
};
