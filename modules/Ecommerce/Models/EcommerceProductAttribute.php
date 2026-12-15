<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Ecommerce-Model-EcommerceProductAttribute
 *
 * Flat facet (brand, pack size, organic flag, ...) on a product. Replaces
 * Food's variant-group/option shape — nothing here needs a "choose one" UI.
 */
class EcommerceProductAttribute extends Model
{
    protected $table = 'ecommerce_product_attributes';

    protected $fillable = [
        'ecommerce_product_id',
        'attribute_name',
        'attribute_value',
        'sort_order',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(EcommerceProduct::class, 'ecommerce_product_id');
    }
}
