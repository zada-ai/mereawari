<?php

namespace Modules\Grocery\Models;

use App\Models\Admin\VehicleType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Grocery-Model-GroceryDeliveryVehicleType
 *
 * Allowlist mapping of taxi vehicle types eligible for grocery delivery.
 */
class GroceryDeliveryVehicleType extends Model
{
    protected $table = 'grocery_delivery_vehicle_types';

    protected $fillable = [
        'vehicle_type_id',
    ];

    /** Underlying taxi vehicle type enabled for grocery trips. */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class, 'vehicle_type_id');
    }
}
