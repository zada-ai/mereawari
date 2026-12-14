<?php

namespace Modules\Grocery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Grocery-Model-GroceryOrderItem
 *
 * Snapshot line item on a grocery order (qty, price at time of order).
 */
class GroceryOrderItem extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'grocery_order_items';

    protected $fillable = [
        'grocery_order_id',
        'grocery_product_id',
        'quantity',
        'base_price',
        'price',
        'discount',
        'discount_type',
        'status',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'base_price' => 'float',
        'price' => 'float',
        'discount' => 'float',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(GroceryOrder::class, 'grocery_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(GroceryProduct::class, 'grocery_product_id');
    }
}
