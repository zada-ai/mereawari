<?php

namespace Modules\FoodDelivery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Food-Model-FoodOrderCancellation
 *
 * Cancellation event with fee/refund/compensation snapshot for an order.
 */
class FoodOrderCancellation extends Model
{
    use UuidModel;

    protected $table = 'food_order_cancellations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'food_order_id',
        'cancelled_by',
        'stage',
        'reason_id',
        'reason_code',
        'reason_text',
        'policy_id',
        'idempotency_key',
        'chargeable_base',
        'customer_fee',
        'refund_amount',
        'driver_compensation',
        'store_compensation',
        'platform_amount',
        'refund_channel',
        'meta',
    ];

    protected $casts = [
        'chargeable_base' => 'float',
        'customer_fee' => 'float',
        'refund_amount' => 'float',
        'driver_compensation' => 'float',
        'store_compensation' => 'float',
        'platform_amount' => 'float',
        'meta' => 'array',
    ];

    /** Order that was cancelled. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(FoodOrder::class, 'food_order_id');
    }

    /** Cancellation policy applied to this event. */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(FoodCancellationPolicy::class, 'policy_id');
    }

    /** Selected cancellation reason, if any. */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(FoodCancellationReason::class, 'reason_id');
    }

    /** Fee breakdown rows for this cancellation. */
    public function breakdowns(): HasMany
    {
        return $this->hasMany(FoodCancellationFeeBreakdown::class, 'food_order_cancellation_id');
    }

    /** Compensation records issued from this cancellation. */
    public function compensations(): HasMany
    {
        return $this->hasMany(FoodCompensation::class, 'food_order_cancellation_id');
    }
}
