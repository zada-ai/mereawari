<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecommerce_orders', function (Blueprint $table) {
            $table->decimal('platform_fee_total', 10, 2)->default(0)->after('handling_total');
        });
        Schema::table('ecommerce_sub_orders', function (Blueprint $table) {
            // The customer's convenience fee, this share's part of it. Platform revenue: never in seller_net.
            $table->decimal('platform_fee', 10, 2)->default(0)->after('handling_fee');
        });
        Schema::table('ecommerce_stores', function (Blueprint $table) {
            // Smallest items total this seller accepts; empty falls back to the marketplace setting.
            $table->decimal('minimum_order_value', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ecommerce_orders', fn (Blueprint $t) => $t->dropColumn('platform_fee_total'));
        Schema::table('ecommerce_sub_orders', fn (Blueprint $t) => $t->dropColumn('platform_fee'));
        Schema::table('ecommerce_stores', fn (Blueprint $t) => $t->dropColumn('minimum_order_value'));
    }
};
