<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery by the Courier module. A packed sub-order is handed to a courier job (`courier_order_id`); the
 * checkout's courier price is snapshotted (`courier_total_price`, `courier_driver_amount`) so the job is created
 * at the price the customer saw. Timestamps record the delivery lifecycle (and `delivered_at` starts the seller's
 * payout hold later). A failed delivery records who was at fault, which decides the refund.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecommerce_sub_orders', function (Blueprint $table) {
            if (Schema::hasColumn('ecommerce_sub_orders', 'courier_order_id')) {
                return;
            }
            $table->decimal('courier_total_price', 10, 2)->nullable()->after('courier_size_tier_id');
            $table->decimal('courier_driver_amount', 10, 2)->nullable()->after('courier_total_price');
            $table->uuid('courier_order_id')->nullable()->index()->after('courier_driver_amount');
            $table->uuid('courier_return_order_id')->nullable()->index()->after('courier_order_id');
            $table->string('pickup_code', 8)->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->timestamp('handed_off_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('courier_unavailable_at')->nullable();
            $table->timestamp('delivery_failed_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->string('delivery_failure_code', 40)->nullable();
            $table->string('delivery_fault', 12)->nullable(); // customer | platform | seller
        });
    }

    public function down(): void
    {
        Schema::table('ecommerce_sub_orders', function (Blueprint $table) {
            if (Schema::hasColumn('ecommerce_sub_orders', 'courier_order_id')) {
                $table->dropIndex(['courier_order_id']);
                $table->dropIndex(['courier_return_order_id']);
                $table->dropColumn([
                    'courier_total_price', 'courier_driver_amount', 'courier_order_id', 'courier_return_order_id', 'pickup_code', 'driver_name',
                    'handed_off_at', 'picked_up_at', 'delivered_at', 'courier_unavailable_at', 'delivery_failed_at', 'returned_at',
                    'delivery_failure_code', 'delivery_fault',
                ]);
            }
        });
    }
};
