<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Ecommerce-Model-EcommerceProductOption
 *
 * One variant axis of a product (e.g. "Size"), with its selectable values.
 */
class EcommerceProductOption extends Model
{
    protected $table = 'ecommerce_product_options';

    protected $fillable = ['ecommerce_product_id', 'name', 'sort_order'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(EcommerceProduct::class, 'ecommerce_product_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(EcommerceProductOptionValue::class, 'ecommerce_product_option_id')->orderBy('sort_order')->orderBy('id');
    }
}
