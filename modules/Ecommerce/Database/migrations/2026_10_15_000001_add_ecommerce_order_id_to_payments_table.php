<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gateway payments for a marketplace order are keyed by the parent order's uuid. Wired in the
 * foundation phase (not left for checkout) so online payments never silently lose the order link.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payments')) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'ecommerce_order_id')) {
                $table->uuid('ecommerce_order_id')->nullable();
                $table->index(['user_id', 'ecommerce_order_id', 'status'], 'payments_user_ecom_order_status_idx');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('payments')) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'ecommerce_order_id')) {
                $table->dropIndex('payments_user_ecom_order_status_idx');
                $table->dropColumn('ecommerce_order_id');
            }
        });
    }
};
