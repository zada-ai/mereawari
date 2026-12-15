<?php

namespace Modules\FoodDelivery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodCompensation
 *
 * Compensation credit owed to a driver or store after a cancellation.
 */
class FoodCompensation extends Model
{
    use UuidModel;

    protected $table = 'food_compensations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'food_order_id',
        'food_order_cancellation_id',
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

    /** Order this compensation relates to. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(FoodOrder::class, 'food_order_id');
    }

    /** Cancellation that triggered this compensation. */
    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(FoodOrderCancellation::class, 'food_order_cancellation_id');
    }
}
