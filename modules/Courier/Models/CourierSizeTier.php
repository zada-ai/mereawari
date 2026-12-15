<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Courier-Model-CourierSizeTier
 *
 * Parcel size/weight class with a flat per-parcel fare add-on.
 */
class CourierSizeTier extends Model
{
    protected $table = 'courier_size_tiers';

    protected $fillable = [
        'code', 'name', 'max_weight_kg', 'max_length_cm', 'max_width_cm', 'max_height_cm',
        'fare_amount', 'sort_order', 'active',
    ];

    protected $casts = ['active' => 'boolean'];
}
