<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Ecommerce-Model-EcommerceSellerLedgerEntry
 *
 * One signed line of a seller's money trail. Never edited: corrections are new entries.
 */
class EcommerceSellerLedgerEntry extends Model
{
    public const SALE = 'sale';

    public const RETURN_REFUND = 'return_refund';

    public const RETURN_SHIPPING = 'return_shipping';

    public const ADJUSTMENT = 'adjustment';

    protected $table = 'ecommerce_seller_ledger';

    protected $fillable = [
        'ecommerce_store_id', 'ecommerce_sub_order_id', 'ecommerce_return_request_id', 'type', 'amount', 'available_at',
        'payout_id', 'idempotency_key', 'note', 'created_by',
    ];

    protected $casts = ['amount' => 'float', 'available_at' => 'datetime'];
}
