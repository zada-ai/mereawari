<?php

namespace Modules\Grocery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Grocery-Model-GroceryProductAttribute
 *
 * Flat facet (brand, pack size, organic flag, ...) on a product. Replaces
 * Food's variant-group/option shape — nothing here needs a "choose one" UI.
 */
class GroceryProductAttribute extends Model
{
    protected $table = 'grocery_product_attributes';

    protected $fillable = [
        'grocery_product_id',
        'attribute_name',
        'attribute_value',
        'sort_order',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(GroceryProduct::class, 'grocery_product_id');
    }
}
