<?php

namespace Modules\FoodDelivery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Food-Model-FoodCancellationPolicy
 *
 * Named cancellation policy with free-cancel windows and compensation rules.
 */
class FoodCancellationPolicy extends Model
{
    use UuidModel;

    protected $table = 'food_cancellation_policies';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'name',
        'code',
        'is_default',
        'is_active',
        'free_cancel_seconds',
        'soft_after_accept_seconds',
        'accept_timeout_mins',
        'allow_until_picked_up',
        'driver_comp_assigned',
        'driver_comp_arrived',
        'store_comp_preparing_pct',
        'store_free_cancel_quota_monthly',
        'store_penalty_amount',
        'meta',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'free_cancel_seconds' => 'integer',
        'soft_after_accept_seconds' => 'integer',
        'accept_timeout_mins' => 'integer',
        'allow_until_picked_up' => 'boolean',
        'driver_comp_assigned' => 'float',
        'driver_comp_arrived' => 'float',
        'store_comp_preparing_pct' => 'float',
        'store_free_cancel_quota_monthly' => 'integer',
        'store_penalty_amount' => 'float',
        'meta' => 'array',
    ];

    /** Stage/actor fee rules belonging to this policy. */
    public function feeRules(): HasMany
    {
        return $this->hasMany(FoodCancellationFeeRule::class, 'food_cancellation_policy_id');
    }

    /** Order cancellations that applied this policy. */
    public function cancellations(): HasMany
    {
        return $this->hasMany(FoodOrderCancellation::class, 'policy_id');
    }
}
