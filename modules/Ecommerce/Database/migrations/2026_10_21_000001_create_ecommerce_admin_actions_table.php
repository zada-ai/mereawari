<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who did what to an order, return or payout, and why: money and stock decisions leave a trail. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecommerce_admin_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('admin_id')->nullable()->index();
            $table->string('action', 40);
            $table->string('subject_type', 24); // sub_order | return | payout | seller | ledger
            $table->string('subject_id', 40);
            $table->unsignedBigInteger('ecommerce_store_id')->nullable()->index();
            $table->string('note', 1000)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['subject_type', 'subject_id'], 'ecom_audit_subject_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_admin_actions');
    }
};
