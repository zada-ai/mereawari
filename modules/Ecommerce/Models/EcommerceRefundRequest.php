<?php

namespace Modules\Ecommerce\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Ecommerce-Model-EcommerceRefundRequest
 *
 * Money owed back to a customer who paid online. Completed by an admin after refunding through the
 * payment provider; see the migration for the workflow.
 */
class EcommerceRefundRequest extends Model
{
    public const REQUESTED = 'requested';

    public const COMPLETED = 'completed';

    public const DECLINED = 'declined';

    protected $table = 'ecommerce_refund_requests';

    protected $fillable = [
        'ecommerce_order_id',
        'ecommerce_sub_order_id',
        'user_id',
        'payment_id',
        'reference',
        'original_amount',
        'refund_amount',
        'gateway',
        'status',
        'cancelled_by',
        'reason',
        'admin_notes',
        'psp_reference',
        'processed_by',
        'processed_at',
    ];

    protected $casts = [
        'original_amount' => 'float',
        'refund_amount' => 'float',
        'processed_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(EcommerceOrder::class, 'ecommerce_order_id');
    }

    public function subOrder(): BelongsTo
    {
        return $this->belongsTo(EcommerceSubOrder::class, 'ecommerce_sub_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
