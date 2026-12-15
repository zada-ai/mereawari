<?php

namespace Modules\Pharmacy\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyRefundRequest
 *
 * Customer refund request for a cancelled or disputed pharmacy order payment.
 */
class PharmacyRefundRequest extends Model
{
    protected $table = 'pharmacy_refund_requests';

    protected $fillable = [
        'pharmacy_order_id',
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(PharmacyOrder::class, 'pharmacy_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
