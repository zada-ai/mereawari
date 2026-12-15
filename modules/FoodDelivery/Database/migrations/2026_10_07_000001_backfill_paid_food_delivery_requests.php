<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Delivery requests created before is_paid was copied from the food order
     * made the driver app show "Waiting for Payment" on already-paid orders.
     */
    public function up(): void
    {
        DB::table('requests')
            ->whereIn('id', DB::table('food_orders')
                ->where('is_paid', true)
                ->whereNotNull('request_id')
                ->select('request_id'))
            ->where('is_paid', false)
            ->where('is_completed', false)
            ->where('is_cancelled', false)
            ->update(['is_paid' => true]);
    }

    public function down(): void
    {
        // Data fix only; nothing to revert.
    }
};
