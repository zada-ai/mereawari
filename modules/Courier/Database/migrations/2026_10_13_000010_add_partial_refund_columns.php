<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Partial-failure compensation.
 *
 * courier_parcels.size_fare: what the customer was actually charged for this parcel's size, saved
 * at booking. Tiers can be edited later, so the refund must not depend on today's tier price.
 *
 * courier_orders.partial_refund_*: the customer's refund when a job completed but some parcels did
 * not arrive. status: none (nothing due) | paid (credited to the wallet) | manual (no wallet to
 * credit, an admin settles it). NULL = not decided yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_parcels', 'size_fare')) {
            Schema::table('courier_parcels', function (Blueprint $table) {
                $table->decimal('size_fare', 12, 2)->default(0);
            });
        }

        if (! Schema::hasColumn('courier_orders', 'partial_refund_status')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->decimal('partial_refund_amount', 12, 2)->default(0);
                $table->string('partial_refund_status', 20)->nullable();
                $table->unsignedSmallInteger('partial_refund_parcels')->default(0);
                $table->string('partial_refund_note')->nullable();
                $table->timestamp('partial_refunded_at')->nullable();
                $table->index(['status', 'partial_refund_status'], 'courier_orders_partial_refund_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_orders', 'partial_refund_status')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->dropIndex('courier_orders_partial_refund_idx');
                $table->dropColumn(['partial_refund_amount', 'partial_refund_status', 'partial_refund_parcels', 'partial_refund_note', 'partial_refunded_at']);
            });
        }

        if (Schema::hasColumn('courier_parcels', 'size_fare')) {
            Schema::table('courier_parcels', fn (Blueprint $t) => $t->dropColumn('size_fare'));
        }
    }
};
