<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Ecommerce-Model-EcommerceReturnItem
 */
class EcommerceReturnItem extends Model
{
    protected $table = 'ecommerce_return_items';

    protected $fillable = ['ecommerce_return_request_id', 'ecommerce_sub_order_item_id', 'quantity', 'line_amount', 'tax_amount', 'commission_reversed', 'discount_amount'];

    protected $casts = ['quantity' => 'integer', 'line_amount' => 'float', 'tax_amount' => 'float', 'commission_reversed' => 'float', 'discount_amount' => 'float'];

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(EcommerceSubOrderItem::class, 'ecommerce_sub_order_item_id');
    }
}
