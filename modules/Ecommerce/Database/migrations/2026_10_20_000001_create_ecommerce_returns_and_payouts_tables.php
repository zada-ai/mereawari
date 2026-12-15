<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Returns (customer-initiated, after delivery) and the seller money trail.
 *
 *  - ecommerce_return_requests / _items: one return of some lines of a delivered share; the refund breakdown is
 *    computed once and stored, so what the customer was shown is what is paid.
 *  - ecommerce_seller_ledger: append-only signed entries per seller (sale credit at delivery, return debits, manual
 *    adjustments, payout sweeps). The balance is the sum; a unique idempotency key stops double posting.
 *  - ecommerce_seller_payouts: a batch of ledger entries an admin pays outside the system and marks paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecommerce_return_requests', function (Blueprint $table) {
            $table->id();
            $table->string('return_no', 32)->unique();
            $table->uuid('ecommerce_order_id')->index();
            $table->unsignedBigInteger('ecommerce_sub_order_id')->index();
            $table->unsignedBigInteger('ecommerce_store_id')->index();
            $table->unsignedInteger('user_id')->index();
            $table->string('client_token', 64)->nullable();

            $table->string('status', 24)->default('requested');
            $table->string('reason_code', 32);
            $table->text('reason_note')->nullable();
            $table->json('photos')->nullable();
            $table->string('fault', 10); // customer | seller | platform: who pays for the return

            $table->timestamp('decide_by')->nullable();      // seller's deadline for a change-of-mind request
            $table->timestamp('approved_at')->nullable();
            $table->string('approved_by', 10)->nullable();   // auto | seller | admin
            $table->timestamp('rejected_at')->nullable();
            $table->string('reject_reason')->nullable();
            $table->string('dispute_by', 10)->nullable();    // customer | seller | system
            $table->text('dispute_note')->nullable();
            $table->text('admin_note')->nullable();
            $table->unsignedInteger('decided_by_admin')->nullable();

            // Refund breakdown, frozen at request time (re-computed only if an admin changes who is at fault).
            $table->decimal('items_refund', 12, 2)->default(0);
            $table->decimal('tax_refund', 12, 2)->default(0);
            $table->decimal('handling_refund', 12, 2)->default(0);
            $table->decimal('shipping_refund', 12, 2)->default(0);
            $table->decimal('return_shipping_charge', 12, 2)->default(0); // taken from the customer's refund
            $table->decimal('refund_amount', 12, 2)->default(0);          // what the customer receives
            $table->decimal('commission_reversed', 12, 2)->default(0);
            $table->decimal('seller_debit', 12, 2)->default(0);           // what the seller gives back (items net of commission, handling)
            $table->decimal('seller_shipping_debit', 12, 2)->default(0);  // seller-fault shipping costs
            $table->decimal('return_shipping_cost', 12, 2)->default(0);   // what the return courier job is priced at

            $table->uuid('courier_order_id')->nullable();
            $table->string('pickup_code', 8)->nullable();   // the customer gives it to the driver
            $table->string('receive_code', 8)->nullable();  // the seller gives it to the driver
            $table->string('driver_name')->nullable();
            $table->timestamp('pickup_unavailable_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('auto_release_at')->nullable();
            $table->boolean('resellable')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'client_token'], 'ecom_ret_client_uq');
            $table->index(['ecommerce_sub_order_id', 'status'], 'ecom_ret_sub_status_idx');
            $table->index(['ecommerce_store_id', 'status'], 'ecom_ret_store_status_idx');
            $table->index(['status', 'decide_by'], 'ecom_ret_decide_idx');
            $table->index(['status', 'auto_release_at'], 'ecom_ret_release_idx');
        });

        Schema::create('ecommerce_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_return_request_id')->index();
            $table->unsignedBigInteger('ecommerce_sub_order_item_id')->index();
            $table->unsignedSmallInteger('quantity');
            $table->decimal('line_amount', 12, 2);
            $table->decimal('tax_amount', 10, 2)->default(0);
            $table->decimal('commission_reversed', 10, 2)->default(0);
            $table->timestamps();

            $table->foreign('ecommerce_return_request_id', 'ecom_reti_ret_fk')->references('id')->on('ecommerce_return_requests')->cascadeOnDelete();
        });

        Schema::create('ecommerce_seller_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('payout_no', 32)->unique();
            $table->unsignedBigInteger('ecommerce_store_id')->index();
            $table->decimal('amount', 12, 2);
            $table->unsignedInteger('entry_count')->default(0);
            $table->string('status', 12)->default('pending'); // pending | paid | cancelled
            $table->string('reference_no')->nullable();
            $table->text('notes')->nullable();
            $table->json('payout_snapshot')->nullable();      // bank/UPI details at the time of the batch
            $table->unsignedInteger('processed_by')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['ecommerce_store_id', 'status'], 'ecom_payout_store_status_idx');
        });

        Schema::create('ecommerce_seller_ledger', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_store_id');
            $table->unsignedBigInteger('ecommerce_sub_order_id')->nullable();
            $table->unsignedBigInteger('ecommerce_return_request_id')->nullable();
            $table->string('type', 24); // sale | return_refund | return_shipping | adjustment
            $table->decimal('amount', 12, 2); // signed: credits positive, debits negative
            $table->timestamp('available_at')->nullable(); // credits count toward a payout from this moment
            $table->unsignedBigInteger('payout_id')->nullable();
            $table->string('idempotency_key', 80)->unique();
            $table->string('note')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['ecommerce_store_id', 'payout_id', 'available_at'], 'ecom_ledger_store_open_idx');
            $table->index('ecommerce_sub_order_id', 'ecom_ledger_sub_idx');
        });

        Schema::table('ecommerce_sub_orders', function (Blueprint $table) {
            $table->timestamp('return_deadline_at')->nullable()->after('delivered_at');
            $table->timestamp('payout_withheld_at')->nullable();
            $table->string('payout_withheld_reason')->nullable();
        });

        Schema::table('ecommerce_stores', function (Blueprint $table) {
            $table->timestamp('payout_withheld_at')->nullable();
            $table->string('payout_withheld_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ecommerce_stores', function (Blueprint $table) {
            $table->dropColumn(['payout_withheld_at', 'payout_withheld_reason']);
        });
        Schema::table('ecommerce_sub_orders', function (Blueprint $table) {
            $table->dropColumn(['return_deadline_at', 'payout_withheld_at', 'payout_withheld_reason']);
        });
        Schema::dropIfExists('ecommerce_seller_ledger');
        Schema::dropIfExists('ecommerce_seller_payouts');
        Schema::dropIfExists('ecommerce_return_items');
        Schema::dropIfExists('ecommerce_return_requests');
    }
};
