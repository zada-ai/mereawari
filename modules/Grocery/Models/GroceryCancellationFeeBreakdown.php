<?php

namespace Modules\Grocery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Grocery-Model-GroceryCancellationFeeBreakdown
 *
 * Line-item fee/credit amount attributed to a party on a cancellation.
 */
class GroceryCancellationFeeBreakdown extends Model
{
    use UuidModel;

    protected $table = 'grocery_cancellation_fee_breakdowns';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'grocery_order_cancellation_id',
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

    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(GroceryOrderCancellation::class, 'grocery_order_cancellation_id');
    }
}
