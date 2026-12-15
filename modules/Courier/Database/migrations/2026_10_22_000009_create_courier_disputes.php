<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A customer's report that a delivered job went wrong, and what the admin decided. One per job.
        Schema::create('courier_disputes', function (Blueprint $table) {
            $table->id();
            $table->uuid('courier_order_id')->unique();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('driver_id')->nullable();
            $table->string('reason_code', 40);
            $table->string('note', 1000)->nullable();
            $table->json('photos')->nullable();
            $table->string('status', 12)->default('open'); // open | approved | rejected
            $table->decimal('amount_requested_max', 12, 2)->default(0); // the most that could be refunded
            $table->decimal('resolution_amount', 12, 2)->default(0);
            $table->boolean('driver_charged')->default(false);
            $table->string('admin_note', 500)->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'courier_disputes_status_idx');
            $table->index('user_id', 'courier_disputes_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_disputes');
    }
};
