<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grocery_store_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grocery_store_id');
            $table->decimal('amount', 12, 2)->default(0);
            $table->unsignedInteger('order_count')->default(0);
            $table->string('status')->default('pending');
            $table->timestamp('period_from')->nullable();
            $table->timestamp('period_to')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('reference_no')->nullable();
            $table->unsignedInteger('processed_by')->nullable();
            $table->json('payout_snapshot')->nullable();
            $table->timestamps();

            $table->foreign('grocery_store_id')->references('id')->on('grocery_stores')->cascadeOnDelete();
        });

        Schema::create('grocery_store_payout_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grocery_store_payout_id');
            $table->uuid('grocery_order_id');
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->timestamps();

            $table->foreign('grocery_store_payout_id', 'gspo_payout_fk')
                ->references('id')->on('grocery_store_payouts')->cascadeOnDelete();
            $table->foreign('grocery_order_id', 'gspo_order_fk')
                ->references('id')->on('grocery_orders')->cascadeOnDelete();
        });

        Schema::table('grocery_orders', function (Blueprint $table) {
            $table->foreign('grocery_store_payout_id')->references('id')->on('grocery_store_payouts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('grocery_orders', function (Blueprint $table) {
            $table->dropForeign(['grocery_store_payout_id']);
        });

        Schema::dropIfExists('grocery_store_payout_orders');
        Schema::dropIfExists('grocery_store_payouts');
    }
};
