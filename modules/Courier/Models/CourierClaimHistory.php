<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Courier-Model-CourierClaimHistory
 *
 * Audit row for each claim / release / expiry of a pool job.
 */
class CourierClaimHistory extends Model
{
    protected $table = 'courier_claim_history';

    public $timestamps = false;

    protected $fillable = ['courier_order_id', 'driver_id', 'action', 'reason', 'penalty_amount', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(CourierOrder::class, 'courier_order_id');
    }
}
