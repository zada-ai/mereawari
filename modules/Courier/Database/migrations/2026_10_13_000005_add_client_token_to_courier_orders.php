<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency key from the customer app: a double-tap or a retried request after a flaky network
 * must not place (and charge for) two jobs. Unique per customer; NULL for dispatcher bookings.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_orders', 'client_token')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->string('client_token', 64)->nullable()->after('order_no');
                $table->unique(['user_id', 'client_token'], 'courier_orders_client_token_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_orders', 'client_token')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->dropUnique('courier_orders_client_token_unique');
                $table->dropColumn('client_token');
            });
        }
    }
};
