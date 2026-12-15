<?php

namespace Modules\FoodDelivery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodRefundRequest
 *
 * Customer refund request for a cancelled or disputed food order payment.
 */
class FoodRefundRequest extends Model
{
    protected $table = 'food_refund_requests';

    protected $fillable = [
        'food_order_id',
        'user_id',
        'payment_id',
        'original_amount',
        'cancellation_fee',
        'refund_amount',
        'gateway',
        'status',
        'cancelled_by',
        'admin_notes',
        'psp_reference',
        'processed_by',
        'processed_at',
    ];

    protected $casts = [
        'original_amount' => 'float',
        'cancellation_fee' => 'float',
        'refund_amount' => 'float',
        'processed_at' => 'datetime',
    ];

    /** Order this refund applies to. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(FoodOrder::class, 'food_order_id');
    }

    /** Customer who requested the refund. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
