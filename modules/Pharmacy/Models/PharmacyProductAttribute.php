<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyProductAttribute
 *
 * Flat facet (brand, pack size, organic flag, ...) on a product. Replaces
 * Food's variant-group/option shape — nothing here needs a "choose one" UI.
 */
class PharmacyProductAttribute extends Model
{
    protected $table = 'pharmacy_product_attributes';

    protected $fillable = [
        'pharmacy_product_id',
        'attribute_name',
        'attribute_value',
        'sort_order',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(PharmacyProduct::class, 'pharmacy_product_id');
    }
}
