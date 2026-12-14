<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyStorePayoutOrder
 *
 * Pivot row linking a store payout batch to an included order net amount.
 */
class PharmacyStorePayoutOrder extends Model
{
    protected $table = 'pharmacy_store_payout_orders';

    protected $fillable = [
        'pharmacy_store_payout_id',
        'pharmacy_order_id',
        'net_amount',
    ];

    protected $casts = [
        'net_amount' => 'float',
    ];

    public function payout(): BelongsTo
    {
        return $this->belongsTo(PharmacyStorePayout::class, 'pharmacy_store_payout_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PharmacyOrder::class, 'pharmacy_order_id');
    }
}
