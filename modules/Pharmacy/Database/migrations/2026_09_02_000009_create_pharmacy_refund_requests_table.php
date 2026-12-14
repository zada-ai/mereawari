<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_refund_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('pharmacy_order_id');
            $table->unsignedInteger('user_id');
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->decimal('original_amount', 12, 2)->default(0);
            $table->decimal('cancellation_fee', 12, 2)->default(0);
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->string('gateway')->nullable();
            $table->string('status')->default('pending');
            $table->string('cancelled_by')->nullable();
            $table->text('admin_notes')->nullable();
            $table->string('psp_reference')->nullable();
            $table->unsignedInteger('processed_by')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->foreign('pharmacy_order_id')->references('id')->on('pharmacy_orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_refund_requests');
    }
};
