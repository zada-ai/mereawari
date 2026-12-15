<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Courier-Model-CourierStopProof
 *
 * Captured proof (photo, OTP or signature) for a stop.
 */
class CourierStopProof extends Model
{
    protected $table = 'courier_stop_proofs';

    protected $fillable = [
        'courier_stop_id', 'driver_id', 'type', 'file_path', 'value',
        'verified', 'captured_lat', 'captured_lng', 'captured_at',
    ];

    protected $casts = ['verified' => 'boolean', 'captured_at' => 'datetime'];

    public function stop(): BelongsTo
    {
        return $this->belongsTo(CourierStop::class, 'courier_stop_id');
    }
}
