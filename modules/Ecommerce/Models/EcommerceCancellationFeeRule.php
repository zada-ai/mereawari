<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

class EcommerceCancellationFeeRule extends Model
{
    protected $table = 'ecommerce_cancellation_fee_rules';

    protected $guarded = [];

    protected $casts = ['fee_value' => 'float', 'fee_cap' => 'float', 'delivery_refund_pct' => 'float', 'is_active' => 'boolean'];
}
