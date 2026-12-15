<?php

namespace Modules\Pharmacy\Models;

use App\Models\Admin\VehicleType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyDeliveryVehicleType
 *
 * Allowlist mapping of taxi vehicle types eligible for pharmacy delivery.
 */
class PharmacyDeliveryVehicleType extends Model
{
    protected $table = 'pharmacy_delivery_vehicle_types';

    protected $fillable = [
        'vehicle_type_id',
    ];

    /** Underlying taxi vehicle type enabled for pharmacy trips. */
    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class, 'vehicle_type_id');
    }
}
