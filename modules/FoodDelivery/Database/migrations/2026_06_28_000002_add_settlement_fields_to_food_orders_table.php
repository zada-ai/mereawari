<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('food_orders', 'admin_commission_amount')) {
                $table->decimal('admin_commission_amount', 12, 2)->default(0)->after('store_price');
            }
            if (! Schema::hasColumn('food_orders', 'promo_discount_amount')) {
                $table->decimal('promo_discount_amount', 12, 2)->default(0)->after('admin_commission_amount');
            }
            if (! Schema::hasColumn('food_orders', 'offer_discount_amount')) {
                $table->decimal('offer_discount_amount', 12, 2)->default(0)->after('promo_discount_amount');
            }
            if (! Schema::hasColumn('food_orders', 'store_net_amount')) {
                $table->decimal('store_net_amount', 12, 2)->default(0)->after('offer_discount_amount');
            }
            if (! Schema::hasColumn('food_orders', 'delivery_fee_platform_amount')) {
                $table->decimal('delivery_fee_platform_amount', 12, 2)->default(0)->after('delivery_fee');
            }
            if (! Schema::hasColumn('food_orders', 'delivery_fee_driver_amount')) {
                $table->decimal('delivery_fee_driver_amount', 12, 2)->default(0)->after('delivery_fee_platform_amount');
            }
            if (! Schema::hasColumn('food_orders', 'food_store_payout_id')) {
                $table->unsignedBigInteger('food_store_payout_id')->nullable()->after('is_payout');
            }
            if (! Schema::hasColumn('food_orders', 'settlement_finalized_at')) {
                $table->timestamp('settlement_finalized_at')->nullable()->after('food_store_payout_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('food_orders', function (Blueprint $table) {
            foreach ([
                'admin_commission_amount',
                'promo_discount_amount',
                'offer_discount_amount',
                'store_net_amount',
                'delivery_fee_platform_amount',
                'delivery_fee_driver_amount',
                'food_store_payout_id',
                'settlement_finalized_at',
            ] as $column) {
                if (Schema::hasColumn('food_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
