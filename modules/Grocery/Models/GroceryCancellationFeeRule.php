<?php

namespace Modules\Grocery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Grocery-Model-GroceryCancellationFeeRule
 *
 * Fee calculation rule for a policy stage and cancelling actor.
 */
class GroceryCancellationFeeRule extends Model
{
    use UuidModel;

    protected $table = 'grocery_cancellation_fee_rules';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'grocery_cancellation_policy_id',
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
        return $this->belongsTo(GroceryCancellationPolicy::class, 'grocery_cancellation_policy_id');
    }
}
