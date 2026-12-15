<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodStorePayoutOrder
 *
 * Pivot row linking a store payout batch to an included order net amount.
 */
class FoodStorePayoutOrder extends Model
{
    protected $table = 'food_store_payout_orders';

    protected $fillable = [
        'food_store_payout_id',
        'food_order_id',
        'net_amount',
    ];

    protected $casts = [
        'net_amount' => 'float',
    ];

    /** Parent payout batch. */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(FoodStorePayout::class, 'food_store_payout_id');
    }

    /** Order whose net earnings are included. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(FoodOrder::class, 'food_order_id');
    }
}
