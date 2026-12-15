<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyCartItem
 */
class PharmacyCartItem extends Model
{
    protected $table = 'pharmacy_cart_items';

    protected $fillable = [
        'pharmacy_cart_id',
        'pharmacy_product_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    public function cart(): BelongsTo
    {
        return $this->belongsTo(PharmacyCart::class, 'pharmacy_cart_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(PharmacyProduct::class, 'pharmacy_product_id');
    }
}
