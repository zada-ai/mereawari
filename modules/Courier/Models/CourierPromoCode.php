<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Courier-Model-CourierPromoCode
 *
 * A discount code on the delivery fare, with limits and an eligibility scope.
 */
class CourierPromoCode extends Model
{
    protected $table = 'courier_promo_codes';

    protected $fillable = [
        'code', 'description', 'type', 'value', 'min_fare', 'max_discount', 'total_uses_limit', 'per_user_limit',
        'first_order_only', 'zone_id', 'service_level', 'starts_at', 'ends_at', 'active',
    ];

    protected $casts = [
        'value' => 'float',
        'min_fare' => 'float',
        'max_discount' => 'float',
        'first_order_only' => 'boolean',
        'active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function usages(): HasMany
    {
        return $this->hasMany(CourierPromoCodeUsage::class, 'promo_code_id');
    }

    /** Redemptions that still count against the limits (a released one does not). */
    public function activeUsages(): HasMany
    {
        return $this->usages()->whereNull('released_at');
    }
}
