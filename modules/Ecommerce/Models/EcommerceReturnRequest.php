<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Ecommerce\Enums\EcommerceReturnStatus;

/**
 * @group Ecommerce-Model-EcommerceReturnRequest
 *
 * One return of some lines of a delivered seller share. The refund breakdown is frozen on the row.
 */
class EcommerceReturnRequest extends Model
{
    /** Reasons that are the seller's fault: approved at once when photos are attached. */
    public const SELLER_FAULT_REASONS = ['defective', 'damaged', 'wrong_item', 'not_as_described'];

    public const CUSTOMER_FAULT_REASONS = ['changed_mind'];

    protected $table = 'ecommerce_return_requests';

    protected $fillable = [
        'return_no', 'ecommerce_order_id', 'ecommerce_sub_order_id', 'ecommerce_store_id', 'user_id', 'client_token',
        'status', 'reason_code', 'reason_note', 'photos', 'fault',
        'decide_by', 'approved_at', 'approved_by', 'rejected_at', 'reject_reason', 'dispute_by', 'dispute_note', 'admin_note', 'decided_by_admin',
        'items_refund', 'tax_refund', 'handling_refund', 'shipping_refund', 'return_shipping_charge', 'refund_amount',
        'commission_reversed', 'seller_debit', 'seller_shipping_debit', 'return_shipping_cost',
        'courier_order_id', 'pickup_code', 'receive_code', 'driver_name', 'pickup_unavailable_at', 'picked_up_at', 'received_at',
        'auto_release_at', 'resellable', 'refunded_at', 'closed_at',
    ];

    protected $casts = [
        'status' => EcommerceReturnStatus::class,
        'photos' => 'array',
        'resellable' => 'boolean',
        'items_refund' => 'float',
        'tax_refund' => 'float',
        'handling_refund' => 'float',
        'shipping_refund' => 'float',
        'return_shipping_charge' => 'float',
        'refund_amount' => 'float',
        'commission_reversed' => 'float',
        'seller_debit' => 'float',
        'seller_shipping_debit' => 'float',
        'return_shipping_cost' => 'float',
        'decide_by' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'pickup_unavailable_at' => 'datetime',
        'picked_up_at' => 'datetime',
        'received_at' => 'datetime',
        'auto_release_at' => 'datetime',
        'refunded_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(EcommerceReturnItem::class, 'ecommerce_return_request_id')->orderBy('id');
    }

    public function subOrder(): BelongsTo
    {
        return $this->belongsTo(EcommerceSubOrder::class, 'ecommerce_sub_order_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(EcommerceOrder::class, 'ecommerce_order_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(EcommerceStore::class, 'ecommerce_store_id');
    }
}
