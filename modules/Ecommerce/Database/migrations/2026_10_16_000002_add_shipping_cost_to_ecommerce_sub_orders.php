<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `shipping_fee` is what the customer was charged. When free shipping applies it is 0 but the
 * delivery still costs money; `shipping_cost` keeps that real cost so the seller can be charged
 * for it when payouts are calculated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecommerce_sub_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('ecommerce_sub_orders', 'shipping_cost')) {
                $table->decimal('shipping_cost', 10, 2)->default(0)->after('free_shipping_applied');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ecommerce_sub_orders', function (Blueprint $table) {
            if (Schema::hasColumn('ecommerce_sub_orders', 'shipping_cost')) {
                $table->dropColumn('shipping_cost');
            }
        });
    }
};
