<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Ecommerce-Model-EcommerceProductVariant
 *
 * The sellable SKU: price and stock live here, never on the product.
 */
class EcommerceProductVariant extends Model
{
    use SoftDeletes;

    protected $table = 'ecommerce_product_variants';

    protected $fillable = [
        'ecommerce_product_id',
        'ecommerce_store_id',
        'sku',
        'options_key',
        'price',
        'compare_at_price',
        'stock_qty',
        'reserved_qty',
        'weight_grams',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'float',
        'compare_at_price' => 'float',
        'stock_qty' => 'integer',
        'reserved_qty' => 'integer',
        'weight_grams' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $appends = ['available_qty', 'in_stock'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(EcommerceProduct::class, 'ecommerce_product_id');
    }

    public function optionValues(): BelongsToMany
    {
        return $this->belongsToMany(
            EcommerceProductOptionValue::class,
            'ecommerce_variant_option_values',
            'ecommerce_product_variant_id',
            'ecommerce_product_option_value_id'
        );
    }

    /** Units that can still be sold (on hand minus held by unpaid/unconfirmed orders). */
    public function getAvailableQtyAttribute(): int
    {
        return max(0, (int) $this->stock_qty - (int) $this->reserved_qty);
    }

    public function getInStockAttribute(): bool
    {
        return $this->is_active && $this->available_qty > 0;
    }

    /** Human label such as "M / Red" (empty for a simple product). */
    public function optionLabel(): string
    {
        return $this->optionValues->sortBy('ecommerce_product_option_id')->pluck('value')->join(' / ');
    }
}
