<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodCartItem
 *
 * Cart line item with quantity and selected variations/addons.
 */
class FoodCartItem extends Model
{
    protected $table = 'food_cart_items';

    protected $fillable = [
        'food_cart_id',
        'food_menu_item_id',
        'quantity',
        'variations',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'variations' => 'array',
    ];

    /** Parent cart this line belongs to. */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(FoodCart::class, 'food_cart_id');
    }

    /** Menu item added to the cart. */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'food_menu_item_id');
    }
}
