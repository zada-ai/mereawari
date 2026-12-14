<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyOrderItem
 *
 * Snapshot line item on a pharmacy order (qty, price at time of order).
 */
class PharmacyOrderItem extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'pharmacy_order_items';

    protected $fillable = [
        'pharmacy_order_id',
        'pharmacy_product_id',
        'quantity',
        'base_price',
        'price',
        'discount',
        'discount_type',
        'status',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'base_price' => 'float',
        'price' => 'float',
        'discount' => 'float',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PharmacyOrder::class, 'pharmacy_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(PharmacyProduct::class, 'pharmacy_product_id');
    }
}
