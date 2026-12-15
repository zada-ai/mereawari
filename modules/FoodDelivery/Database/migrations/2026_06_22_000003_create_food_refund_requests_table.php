<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('food_refund_requests')) {
            return;
        }

        Schema::create('food_refund_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('food_order_id');
            $table->unsignedInteger('user_id');
            $table->string('payment_id', 16)->nullable();
            $table->decimal('original_amount', 12, 2)->default(0);
            $table->decimal('cancellation_fee', 12, 2)->default(0);
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->string('gateway')->nullable();
            $table->string('status')->default('requested');
            $table->string('cancelled_by')->nullable();
            $table->text('admin_notes')->nullable();
            $table->unsignedInteger('processed_by')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique('food_order_id');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_refund_requests');
    }
};
