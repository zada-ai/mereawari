<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Courier-Model-CourierStop
 *
 * One pickup or drop-off on a courier job, with its own status and proof.
 */
class CourierStop extends Model
{
    protected $table = 'courier_stops';

    protected $fillable = [
        'courier_order_id', 'request_stop_id', 'type', 'sequence', 'driver_sequence',
        'address', 'latitude', 'longitude', 'contact_name', 'contact_mobile', 'instructions',
        'status', 'arrived_at', 'completed_at', 'failure_reason_code', 'failure_note',
        'pod_requirements', 'otp', 'cod_amount',
        'arrived_lat', 'arrived_lng', 'arrival_distance_m', 'arrival_verified', 'arrival_check',
    ];

    protected $casts = [
        'pod_requirements' => 'array',
        'arrived_at' => 'datetime',
        'completed_at' => 'datetime',
        'arrival_verified' => 'boolean',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(CourierOrder::class, 'courier_order_id');
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(CourierStopProof::class, 'courier_stop_id');
    }

    /** Parcels picked up at this stop. */
    public function pickupParcels(): HasMany
    {
        return $this->hasMany(CourierParcel::class, 'pickup_stop_id');
    }

    /** Parcels delivered at this stop. */
    public function dropoffParcels(): HasMany
    {
        return $this->hasMany(CourierParcel::class, 'dropoff_stop_id');
    }

    /** Stop-level proof requirements, falling back to the job's. */
    public function effectivePodRequirements(): array
    {
        return $this->pod_requirements ?? $this->order?->pod_requirements ?? [];
    }
}
