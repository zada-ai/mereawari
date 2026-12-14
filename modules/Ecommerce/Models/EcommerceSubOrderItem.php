<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Ecommerce-Model-EcommerceSubOrderItem
 *
 * Frozen record of one purchased line: it keeps reading correctly after the seller edits or deletes the product.
 */
class EcommerceSubOrderItem extends Model
{
    protected $table = 'ecommerce_sub_order_items';

    protected $fillable = [
        'ecommerce_sub_order_id',
        'ecommerce_product_variant_id',
        'ecommerce_product_id',
        'ecommerce_category_id',
        'product_name',
        'variant_label',
        'sku',
        'image',
        'unit_price',
        'quantity',
        'tax_amount',
        'line_total',
        'commission_percent',
        'discount_amount',
        'is_returnable',
        'return_window_days',
        'weight_grams',
    ];

    protected $casts = [
        'unit_price' => 'float',
        'quantity' => 'integer',
        'tax_amount' => 'float',
        'line_total' => 'float',
        'commission_percent' => 'float',
        'discount_amount' => 'float',
        'is_returnable' => 'boolean',
        'return_window_days' => 'integer',
        'weight_grams' => 'integer',
    ];

    protected $appends = ['image_url'];

    public function subOrder(): BelongsTo
    {
        return $this->belongsTo(EcommerceSubOrder::class, 'ecommerce_sub_order_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/ecommerce/products/'.$this->image) : null;
    }
}
