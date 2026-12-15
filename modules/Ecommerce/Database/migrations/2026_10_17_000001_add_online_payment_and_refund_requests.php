<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online (gateway) payments and their manual refunds.
 *
 * - `payment_expires_at`: an online order unpaid after this instant is released by the sweep.
 * - `paid_at`: when the gateway settled the order.
 * - `ecommerce_refund_requests`: money owed back to a customer who paid through the gateway. Nothing
 *   here moves money: an admin refunds through the payment provider and then records it (the same
 *   manual-PSP workflow Grocery and Food use). Wallet refunds are credited at once and never queued.
 *   `reference` is unique so a refund is queued at most once per cause (sub-order or excess payment).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecommerce_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('ecommerce_orders', 'payment_expires_at')) {
                $table->timestamp('payment_expires_at')->nullable()->index()->after('is_paid');
                $table->timestamp('paid_at')->nullable()->after('payment_expires_at');
            }
        });

        Schema::create('ecommerce_refund_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('ecommerce_order_id');
            $table->unsignedBigInteger('ecommerce_sub_order_id')->nullable()->index();
            $table->unsignedInteger('user_id')->index();
            $table->string('payment_id', 64)->nullable(); // payments.id is a uuid
            $table->string('reference', 64)->unique();
            $table->decimal('original_amount', 12, 2)->default(0);
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->string('gateway', 16)->default('online');
            $table->string('status', 16)->default('requested')->index(); // requested | completed | declined
            $table->string('cancelled_by', 16)->nullable();               // seller | customer | system | admin
            $table->string('reason')->nullable();
            $table->text('admin_notes')->nullable();
            $table->string('psp_reference')->nullable();
            $table->unsignedInteger('processed_by')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->foreign('ecommerce_order_id', 'ecom_refund_order_fk')->references('id')->on('ecommerce_orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_refund_requests');

        Schema::table('ecommerce_orders', function (Blueprint $table) {
            if (Schema::hasColumn('ecommerce_orders', 'payment_expires_at')) {
                $table->dropIndex(['payment_expires_at']);
                $table->dropColumn(['payment_expires_at', 'paid_at']);
            }
        });
    }
};
