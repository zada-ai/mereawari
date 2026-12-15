<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Cash orders whose live shares were all delivered were left "not paid"; mark them paid on the day of the last delivery. */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('ecommerce_orders as o')->where('o.payment_method', 'cod')->where('o.is_paid', false)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('ecommerce_sub_orders as s')->whereColumn('s.ecommerce_order_id', 'o.id')->where('s.status', 'delivered'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ecommerce_sub_orders as s')->whereColumn('s.ecommerce_order_id', 'o.id')
                ->whereNotIn('s.status', ['delivered', 'seller_rejected', 'cancelled', 'expired', 'delivery_failed', 'returning_to_seller', 'returned_to_seller']))
            ->pluck('o.id');
        foreach ($ids as $id) {
            $at = DB::table('ecommerce_sub_orders')->where('ecommerce_order_id', $id)->where('status', 'delivered')->max('delivered_at');
            DB::table('ecommerce_orders')->where('id', $id)->update(['is_paid' => true, 'paid_at' => $at ?? now()]);
        }
    }

    public function down(): void
    {
    }
};
