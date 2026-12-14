<?php

namespace Modules\Pharmacy\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyCancellationFeeRule
 *
 * Fee calculation rule for a policy stage and cancelling actor.
 */
class PharmacyCancellationFeeRule extends Model
{
    use UuidModel;

    protected $table = 'pharmacy_cancellation_fee_rules';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'pharmacy_cancellation_policy_id',
        'stage',
        'cancelled_by',
        'fee_type',
        'fee_value',
        'fee_cap',
        'delivery_refund_pct',
        'warning_key',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'fee_value' => 'float',
        'fee_cap' => 'float',
        'delivery_refund_pct' => 'float',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(PharmacyCancellationPolicy::class, 'pharmacy_cancellation_policy_id');
    }
}
