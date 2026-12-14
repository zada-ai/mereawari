<?php

namespace Modules\Grocery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Grocery-Model-GroceryCartItem
 */
class GroceryCartItem extends Model
{
    protected $table = 'grocery_cart_items';

    protected $fillable = [
        'grocery_cart_id',
        'grocery_product_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    public function cart(): BelongsTo
    {
        return $this->belongsTo(GroceryCart::class, 'grocery_cart_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(GroceryProduct::class, 'grocery_product_id');
    }
}
