<?php

namespace Modules\FoodDelivery\Models;

use App\Models\Admin\VehicleType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodDeliveryVehicleType
 *
 * Allowlist mapping of taxi vehicle types eligible for food delivery.
 */
class FoodDeliveryVehicleType extends Model
{
    protected $table = 'food_delivery_vehicle_types';

    protected $fillable = [
        'vehicle_type_id',
    ];

    /** Underlying taxi vehicle type enabled for food trips. */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class, 'vehicle_type_id');
    }
}
