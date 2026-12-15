<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Courier-Model-CourierParcel
 *
 * A single parcel, tied to one pickup stop and one drop-off stop.
 */
class CourierParcel extends Model
{
    protected $table = 'courier_parcels';

    protected $fillable = [
        'courier_order_id', 'pickup_stop_id', 'dropoff_stop_id', 'size_tier_id', 'category_id',
        'description', 'weight_kg', 'length_cm', 'width_cm', 'height_cm',
        'declared_value', 'is_fragile', 'photo', 'status', 'size_fare', 'category_fare', 'return_of_parcel_id',
    ];

    protected $casts = ['is_fragile' => 'boolean'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(CourierOrder::class, 'courier_order_id');
    }

    public function pickupStop(): BelongsTo
    {
        return $this->belongsTo(CourierStop::class, 'pickup_stop_id');
    }

    public function dropoffStop(): BelongsTo
    {
        return $this->belongsTo(CourierStop::class, 'dropoff_stop_id');
    }

    public function sizeTier(): BelongsTo
    {
        return $this->belongsTo(CourierSizeTier::class, 'size_tier_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CourierParcelCategory::class, 'category_id');
    }
}
