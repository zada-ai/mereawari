<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_prescriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreignId('pharmacy_cart_id')->nullable();
            $table->uuid('pharmacy_order_id')->nullable();
            $table->string('file_path');
            $table->string('status')->default('pending');
            $table->unsignedInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->foreign('user_id', 'pharmacy_rx_user_fk')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('pharmacy_cart_id', 'pharmacy_rx_cart_fk')
                ->references('id')->on('pharmacy_carts')->nullOnDelete();
            $table->foreign('pharmacy_order_id', 'pharmacy_rx_order_fk')
                ->references('id')->on('pharmacy_orders')->nullOnDelete();

            $table->index(['pharmacy_order_id', 'status'], 'pharmacy_rx_order_status_idx');
        });

        Schema::create('pharmacy_prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_prescription_id');
            $table->foreignId('pharmacy_product_id');
            $table->unsignedInteger('quantity_requested')->default(1);
            $table->unsignedInteger('quantity_approved')->nullable();
            $table->timestamps();

            $table->foreign('pharmacy_prescription_id', 'pharmacy_rx_items_rx_fk')
                ->references('id')->on('pharmacy_prescriptions')->cascadeOnDelete();
            $table->foreign('pharmacy_product_id', 'pharmacy_rx_items_product_fk')
                ->references('id')->on('pharmacy_products')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_prescription_items');
        Schema::dropIfExists('pharmacy_prescriptions');
    }
};
