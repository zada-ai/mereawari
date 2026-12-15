<?php

namespace Modules\FoodDelivery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodCancellationFeeBreakdown
 *
 * Line-item fee/credit amount attributed to a party on a cancellation.
 */
class FoodCancellationFeeBreakdown extends Model
{
    use UuidModel;

    protected $table = 'food_cancellation_fee_breakdowns';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'food_order_cancellation_id',
        'label',
        'code',
        'amount',
        'party',
        'sort_order',
    ];

    protected $casts = [
        'amount' => 'float',
        'sort_order' => 'integer',
    ];

    /** Cancellation this breakdown line belongs to. */
    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(FoodOrderCancellation::class, 'food_order_cancellation_id');
    }
}
