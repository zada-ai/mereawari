<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Ecommerce-Model-EcommerceProductImage
 */
class EcommerceProductImage extends Model
{
    protected $table = 'ecommerce_product_images';

    protected $fillable = ['ecommerce_product_id', 'ecommerce_product_variant_id', 'color_value', 'path', 'sort_order'];

    protected $appends = ['url'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(EcommerceProduct::class, 'ecommerce_product_id');
    }

    public function getUrlAttribute(): string
    {
        return asset('storage/uploads/ecommerce/products/'.$this->path);
    }
}
