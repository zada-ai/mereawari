<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodOrderItem
 *
 * Snapshot line item on a food order (qty, price, variations).
 */
class FoodOrderItem extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'food_order_items';

    protected $fillable = [
        'food_order_id',
        'food_menu_item_id',
        'quantity',
        'base_price',
        'price',
        'discount',
        'discount_type',
        'variations',
        'status',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'base_price' => 'float',
        'price' => 'float',
        'discount' => 'float',
        'variations' => 'array',
    ];

    /** Parent order this line belongs to. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(FoodOrder::class, 'food_order_id');
    }

    /** Menu item this line was ordered from. */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'food_menu_item_id');
    }
}
