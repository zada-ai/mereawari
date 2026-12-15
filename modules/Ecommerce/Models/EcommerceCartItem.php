<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Ecommerce-Model-EcommerceCartItem
 */
class EcommerceCartItem extends Model
{
    protected $table = 'ecommerce_cart_items';

    protected $fillable = [
        'ecommerce_cart_id',
        'ecommerce_product_variant_id',
        'ecommerce_store_id',
        'quantity',
        'unit_price_snapshot',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price_snapshot' => 'float',
    ];

    public function cart(): BelongsTo
    {
        return $this->belongsTo(EcommerceCart::class, 'ecommerce_cart_id');
    }

    /** Includes soft-deleted variants so the cart can say "no longer available" instead of vanishing. */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(EcommerceProductVariant::class, 'ecommerce_product_variant_id')->withTrashed();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(EcommerceStore::class, 'ecommerce_store_id');
    }
}
