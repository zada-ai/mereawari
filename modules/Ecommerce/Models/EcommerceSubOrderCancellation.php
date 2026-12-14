<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

class EcommerceSubOrderCancellation extends Model
{
    protected $table = 'ecommerce_sub_order_cancellations';

    protected $guarded = [];

    protected $casts = [
        'chargeable_base' => 'float', 'customer_fee' => 'float', 'refund_amount' => 'float', 'delivery_refund' => 'float',
        'driver_compensation' => 'float', 'platform_amount' => 'float', 'was_paid' => 'boolean',
    ];
}
