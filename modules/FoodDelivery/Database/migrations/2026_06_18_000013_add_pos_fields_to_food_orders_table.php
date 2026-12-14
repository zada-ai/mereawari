<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\FoodDelivery\Enums\FoodOrderChannel;
use Modules\FoodDelivery\Enums\FoodOrderType;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_orders')) {
            return;
        }

        Schema::table('food_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('food_orders', 'order_channel')) {
                $table->string('order_channel')->default(FoodOrderChannel::Online->value)->after('status');
            }
            if (! Schema::hasColumn('food_orders', 'order_type')) {
                $table->string('order_type')->nullable()->after('order_channel');
            }
            if (! Schema::hasColumn('food_orders', 'table_number')) {
                $table->string('table_number')->nullable()->after('order_type');
            }
            if (! Schema::hasColumn('food_orders', 'customer_name')) {
                $table->string('customer_name')->nullable()->after('table_number');
            }
            if (! Schema::hasColumn('food_orders', 'customer_mobile')) {
                $table->string('customer_mobile', 20)->nullable()->after('customer_name');
            }
            if (! Schema::hasColumn('food_orders', 'placed_by_user_id')) {
                $table->unsignedInteger('placed_by_user_id')->nullable()->after('customer_mobile');
            }
            if (! Schema::hasColumn('food_orders', 'payment_method')) {
                $table->string('payment_method')->nullable()->after('payment_opt');
            }
        });

        DB::table('food_orders')
            ->whereNull('order_type')
            ->whereNotNull('delivery_address')
            ->where('delivery_address', '!=', '')
            ->update(['order_type' => FoodOrderType::Delivery->value]);

        DB::table('food_orders')
            ->whereNull('order_type')
            ->update(['order_type' => FoodOrderType::Pickup->value]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('food_orders')) {
            return;
        }

        Schema::table('food_orders', function (Blueprint $table) {
            $columns = [
                'order_channel',
                'order_type',
                'table_number',
                'customer_name',
                'customer_mobile',
                'placed_by_user_id',
                'payment_method',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('food_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
