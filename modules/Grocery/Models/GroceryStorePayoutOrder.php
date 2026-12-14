<?php

namespace Modules\Grocery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Grocery-Model-GroceryStorePayoutOrder
 *
 * Pivot row linking a store payout batch to an included order net amount.
 */
class GroceryStorePayoutOrder extends Model
{
    protected $table = 'grocery_store_payout_orders';

    protected $fillable = [
        'grocery_store_payout_id',
        'grocery_order_id',
        'net_amount',
    ];

    protected $casts = [
        'net_amount' => 'float',
    ];

    public function payout(): BelongsTo
    {
        return $this->belongsTo(GroceryStorePayout::class, 'grocery_store_payout_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(GroceryOrder::class, 'grocery_order_id');
    }
}
