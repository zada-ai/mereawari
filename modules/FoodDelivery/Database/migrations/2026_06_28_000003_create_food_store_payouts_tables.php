<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_store_payouts')) {
            Schema::create('food_store_payouts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('food_store_id')->constrained('food_stores')->cascadeOnDelete();
                $table->decimal('amount', 12, 2)->default(0);
                $table->unsignedInteger('order_count')->default(0);
                $table->string('status')->default('pending');
                $table->date('period_from')->nullable();
                $table->date('period_to')->nullable();
                $table->timestamp('scheduled_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->string('reference_no')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedInteger('processed_by')->nullable();
                $table->timestamps();

                $table->index(['food_store_id', 'status']);
            });
        }

        if (! Schema::hasTable('food_store_payout_orders')) {
            Schema::create('food_store_payout_orders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('food_store_payout_id')->constrained('food_store_payouts')->cascadeOnDelete();
                $table->uuid('food_order_id');
                $table->decimal('net_amount', 12, 2)->default(0);
                $table->timestamps();

                $table->foreign('food_order_id', 'food_store_payout_orders_order_fk')
                    ->references('id')
                    ->on('food_orders')
                    ->cascadeOnDelete();
                $table->unique(['food_store_payout_id', 'food_order_id'], 'food_store_payout_order_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_store_payout_orders');
        Schema::dropIfExists('food_store_payouts');
    }
};
