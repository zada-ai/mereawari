<?php

namespace Modules\Grocery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Grocery-Model-GroceryCompensation
 *
 * Compensation credit owed to a driver or store after a cancellation.
 */
class GroceryCompensation extends Model
{
    use UuidModel;

    protected $table = 'grocery_compensations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'grocery_order_id',
        'grocery_order_cancellation_id',
        'party',
        'party_id',
        'amount',
        'status',
        'remarks',
        'credited_at',
        'meta',
    ];

    protected $casts = [
        'amount' => 'float',
        'credited_at' => 'datetime',
        'meta' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(GroceryOrder::class, 'grocery_order_id');
    }

    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(GroceryOrderCancellation::class, 'grocery_order_cancellation_id');
    }
}
