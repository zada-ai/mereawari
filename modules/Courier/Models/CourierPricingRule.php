<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Courier-Model-CourierPricingRule
 *
 * Base + per-km + per-extra-stop pricing, scoped by zone / vehicle type / service level.
 */
class CourierPricingRule extends Model
{
    protected $table = 'courier_pricing_rules';

    protected $fillable = [
        'zone_id', 'vehicle_type_id', 'service_level', 'base_fare', 'base_distance_km',
        'per_km_fare', 'per_extra_stop_fare', 'min_fare', 'express_multiplier',
        'platform_commission_percent', 'cod_fee_percent', 'active',
    ];

    protected $casts = ['active' => 'boolean'];
}
