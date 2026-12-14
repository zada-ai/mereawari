<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Courier-Model-CourierDeliveryVehicleType
 *
 * Vehicle types eligible for courier delivery (empty table = all allowed).
 */
class CourierDeliveryVehicleType extends Model
{
    protected $table = 'courier_delivery_vehicle_types';

    protected $fillable = ['vehicle_type_id'];
}
