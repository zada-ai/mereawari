<?php

namespace Modules\FoodDelivery\Models;

use App\Base\Uuid\UuidModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodCancellationFeeDue
 *
 * Outstanding cancellation fee owed by a customer, optionally settled later.
 */
class FoodCancellationFeeDue extends Model
{
    use UuidModel;

    protected $table = 'food_cancellation_fee_dues';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'food_order_id',
        'food_order_cancellation_id',
        'amount',
        'is_paid',
        'paid_via',
        'paid_at',
        'settled_food_order_id',
        'meta',
    ];

    protected $casts = [
        'amount' => 'float',
        'is_paid' => 'boolean',
        'paid_at' => 'datetime',
        'meta' => 'array',
    ];

    /** Customer who owes the cancellation fee. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Order that generated this fee due. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(FoodOrder::class, 'food_order_id');
    }

    /** Cancellation record that produced this fee. */
    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(FoodOrderCancellation::class, 'food_order_cancellation_id');
    }
}
