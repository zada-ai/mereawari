<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_orders')) {
            Schema::create('food_orders', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('user_id');
                $table->foreignId('food_store_id');
                $table->string('order_no')->unique();
                $table->string('status')->default('placed');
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
                $table->unsignedTinyInteger('payment_opt')->default(1);
                $table->boolean('is_paid')->default(false);
                $table->string('otp', 10)->nullable();
                $table->boolean('is_payout')->default(false);
                $table->uuid('promo_id')->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();

                $table->foreign('user_id', 'food_orders_user_fk')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
                $table->foreign('food_store_id', 'food_orders_store_fk')
                    ->references('id')
                    ->on('food_stores')
                    ->restrictOnDelete();

                $table->index(['user_id', 'status'], 'food_orders_user_status_idx');
                $table->index(['food_store_id', 'status'], 'food_orders_store_status_idx');
            });
        }

        if (! Schema::hasTable('food_order_items')) {
            Schema::create('food_order_items', function (Blueprint $table) {
                $table->id();
                $table->uuid('food_order_id');
                $table->foreignId('food_menu_item_id');
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('base_price', 12, 2)->default(0);
                $table->decimal('price', 12, 2)->default(0);
                $table->decimal('discount', 12, 2)->default(0);
                $table->string('discount_type')->nullable();
                $table->json('variations')->nullable();
                $table->string('status')->default('active');
                $table->timestamps();

                $table->foreign('food_order_id', 'food_ord_items_order_fk')
                    ->references('id')
                    ->on('food_orders')
                    ->cascadeOnDelete();
                $table->foreign('food_menu_item_id', 'food_ord_items_menu_fk')
                    ->references('id')
                    ->on('food_menu_items')
                    ->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('food_carts')) {
            Schema::create('food_carts', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->unique();
                $table->foreignId('food_store_id');
                $table->timestamps();

                $table->foreign('user_id', 'food_carts_user_fk')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
                $table->foreign('food_store_id', 'food_carts_store_fk')
                    ->references('id')
                    ->on('food_stores')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('food_cart_items')) {
            Schema::create('food_cart_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('food_cart_id');
                $table->foreignId('food_menu_item_id');
                $table->unsignedInteger('quantity')->default(1);
                $table->json('variations')->nullable();
                $table->timestamps();

                $table->foreign('food_cart_id', 'food_cart_items_cart_fk')
                    ->references('id')
                    ->on('food_carts')
                    ->cascadeOnDelete();
                $table->foreign('food_menu_item_id', 'food_cart_items_menu_fk')
                    ->references('id')
                    ->on('food_menu_items')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_cart_items');
        Schema::dropIfExists('food_carts');
        Schema::dropIfExists('food_order_items');
        Schema::dropIfExists('food_orders');
    }
};
