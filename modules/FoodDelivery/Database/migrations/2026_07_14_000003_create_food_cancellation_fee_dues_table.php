<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_cancellation_fee_dues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('user_id');
            $table->uuid('food_order_id');
            $table->uuid('food_order_cancellation_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->boolean('is_paid')->default(false);
            $table->string('paid_via')->nullable(); // wallet
            $table->timestamp('paid_at')->nullable();
            $table->uuid('settled_food_order_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->foreign('user_id', 'fcfd_user_fk')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('food_order_id', 'fcfd_order_fk')->references('id')->on('food_orders')->cascadeOnDelete();

            if (Schema::hasTable('food_order_cancellations')) {
                $table->foreign('food_order_cancellation_id', 'fcfd_cancel_fk')
                    ->references('id')
                    ->on('food_order_cancellations')
                    ->nullOnDelete();
            }

            $table->index(['user_id', 'is_paid'], 'fcfd_user_paid_idx');
            $table->index('food_order_cancellation_id', 'fcfd_cancel_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_cancellation_fee_dues');
    }
};
