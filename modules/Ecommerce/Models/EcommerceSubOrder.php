<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus;

/**
 * @group Ecommerce-Model-EcommerceSubOrder
 *
 * One seller's share of an order.
 */
class EcommerceSubOrder extends Model
{
    protected $table = 'ecommerce_sub_orders';

    protected $fillable = [
        'ecommerce_order_id',
        'ecommerce_store_id',
        'sub_order_no',
        'status',
        'items_total',
        'shipping_fee',
        'free_shipping_applied',
        'shipping_cost',
        'handling_fee',
        'platform_fee',
        'discount_total',
        'tax_total',
        'total',
        'commission_amount',
        'seller_net',
        'courier_size_tier_id',
        'courier_total_price',
        'courier_driver_amount',
        'courier_order_id',
        'courier_return_order_id',
        'pickup_code',
        'driver_name',
        'handed_off_at',
        'picked_up_at',
        'delivered_at',
        'courier_unavailable_at',
        'delivery_failed_at',
        'returned_at',
        'delivery_failure_code',
        'delivery_fault',
        'parcel_weight_grams',
        'delivery_code',
        'seller_confirm_by',
        'confirmed_at',
        'packed_at',
        'cancelled_at',
        'cancel_reason',
        'cancelled_by',
        'refunded_amount',
        'cancellation_fee',
        'estimated_delivery_at',
        'original_estimate_at',
        'return_deadline_at',
        'payout_withheld_at',
        'payout_withheld_reason',
    ];

    protected $casts = [
        'status' => EcommerceSubOrderStatus::class,
        'free_shipping_applied' => 'boolean',
        'items_total' => 'float',
        'shipping_fee' => 'float',
        'shipping_cost' => 'float',
        'handling_fee' => 'float',
        'platform_fee' => 'float',
        'discount_total' => 'float',
        'tax_total' => 'float',
        'total' => 'float',
        'commission_amount' => 'float',
        'seller_net' => 'float',
        'refunded_amount' => 'float',
        'cancellation_fee' => 'float',
        'estimated_delivery_at' => 'datetime',
        'original_estimate_at' => 'datetime',
        'seller_confirm_by' => 'datetime',
        'confirmed_at' => 'datetime',
        'packed_at' => 'datetime',
        'handed_off_at' => 'datetime',
        'picked_up_at' => 'datetime',
        'delivered_at' => 'datetime',
        'return_deadline_at' => 'datetime',
        'payout_withheld_at' => 'datetime',
        'courier_unavailable_at' => 'datetime',
        'delivery_failed_at' => 'datetime',
        'returned_at' => 'datetime',
        'courier_total_price' => 'float',
        'courier_driver_amount' => 'float',
        'cancelled_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(EcommerceOrder::class, 'ecommerce_order_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(EcommerceStore::class, 'ecommerce_store_id');
    }

    public function refundRequests(): HasMany
    {
        return $this->hasMany(EcommerceRefundRequest::class, 'ecommerce_sub_order_id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(EcommerceReturnRequest::class, 'ecommerce_sub_order_id');
    }

    public function deliveryRating(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(EcommerceDeliveryRating::class, 'ecommerce_sub_order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(EcommerceSubOrderItem::class, 'ecommerce_sub_order_id')->orderBy('id');
    }
}
