<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EcommerceCancellationPolicy extends Model
{
    protected $table = 'ecommerce_cancellation_policies';

    protected $guarded = [];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'allow_until_picked_up' => 'boolean',
        'free_cancel_seconds' => 'integer',
        'soft_after_confirm_seconds' => 'integer',
        'driver_comp_assigned' => 'float',
    ];

    public function feeRules(): HasMany
    {
        return $this->hasMany(EcommerceCancellationFeeRule::class, 'ecommerce_cancellation_policy_id');
    }
}
