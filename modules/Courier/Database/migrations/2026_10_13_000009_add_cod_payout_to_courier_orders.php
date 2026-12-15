<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paying the sender the goods cash the driver collected from recipients.
 *
 * cod_payout_status: held (waiting out the hold) | paid | manual (no wallet to credit, an admin
 * pays it outside the system and marks it) | withheld (an admin froze it, e.g. a dispute).
 * NULL means there was no goods cash.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_orders', 'cod_payout_status')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->decimal('cod_payout_amount', 12, 2)->default(0);
                $table->string('cod_payout_status', 20)->nullable();
                $table->timestamp('cod_payout_due_at')->nullable();
                $table->timestamp('cod_paid_out_at')->nullable();
                $table->string('cod_payout_note')->nullable();
                $table->index(['cod_payout_status', 'cod_payout_due_at'], 'courier_orders_cod_payout_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_orders', 'cod_payout_status')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->dropIndex('courier_orders_cod_payout_idx');
                $table->dropColumn(['cod_payout_amount', 'cod_payout_status', 'cod_payout_due_at', 'cod_paid_out_at', 'cod_payout_note']);
            });
        }
    }
};
