<?php

namespace Modules\Pharmacy\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Pharmacy-Model-PharmacyOrderCancellation
 *
 * Cancellation event with fee/refund/compensation snapshot for an order.
 */
class PharmacyOrderCancellation extends Model
{
    use UuidModel;

    protected $table = 'pharmacy_order_cancellations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'pharmacy_order_id',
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(PharmacyOrder::class, 'pharmacy_order_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(PharmacyCancellationPolicy::class, 'policy_id');
    }

    public function reason(): BelongsTo
    {
        return $this->belongsTo(PharmacyCancellationReason::class, 'reason_id');
    }

    public function breakdowns(): HasMany
    {
        return $this->hasMany(PharmacyCancellationFeeBreakdown::class, 'pharmacy_order_cancellation_id');
    }

    public function compensations(): HasMany
    {
        return $this->hasMany(PharmacyCompensation::class, 'pharmacy_order_cancellation_id');
    }
}
