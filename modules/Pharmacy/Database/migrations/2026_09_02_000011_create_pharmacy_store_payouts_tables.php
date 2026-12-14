<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_store_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_store_id');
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

            $table->foreign('pharmacy_store_id')->references('id')->on('pharmacy_stores')->cascadeOnDelete();
        });

        Schema::create('pharmacy_store_payout_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_store_payout_id');
            $table->uuid('pharmacy_order_id');
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->timestamps();

            $table->foreign('pharmacy_store_payout_id', 'pspo_payout_fk')
                ->references('id')->on('pharmacy_store_payouts')->cascadeOnDelete();
            $table->foreign('pharmacy_order_id', 'pspo_order_fk')
                ->references('id')->on('pharmacy_orders')->cascadeOnDelete();
        });

        Schema::table('pharmacy_orders', function (Blueprint $table) {
            $table->foreign('pharmacy_store_payout_id')->references('id')->on('pharmacy_store_payouts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pharmacy_orders', function (Blueprint $table) {
            $table->dropForeign(['pharmacy_store_payout_id']);
        });

        Schema::dropIfExists('pharmacy_store_payout_orders');
        Schema::dropIfExists('pharmacy_store_payouts');
    }
};
