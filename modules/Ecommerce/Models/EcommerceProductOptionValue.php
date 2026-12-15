<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Ecommerce-Model-EcommerceProductOptionValue
 */
class EcommerceProductOptionValue extends Model
{
    protected $table = 'ecommerce_product_option_values';

    protected $fillable = ['ecommerce_product_option_id', 'value', 'sort_order'];

    public function option(): BelongsTo
    {
        return $this->belongsTo(EcommerceProductOption::class, 'ecommerce_product_option_id');
    }
}
