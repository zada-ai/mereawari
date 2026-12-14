<?php

namespace Modules\Ecommerce\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @group Ecommerce-Model-EcommerceOrder
 *
 * Parent order: what the customer paid for in one checkout. Fulfilment status lives on the
 * sub-orders, one per seller.
 */
class EcommerceOrder extends Model
{
    protected $table = 'ecommerce_orders';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'order_no',
        'user_id',
        'client_token',
        'contact_name',
        'contact_phone',
        'delivery_address',
        'delivery_latitude',
        'delivery_longitude',
        'zone_id',
        'payment_method',
        'is_paid',
        'payment_expires_at',
        'paid_at',
        'currency_code',
        'items_total',
        'shipping_total',
        'handling_total',
        'platform_fee_total',
        'promo_code_id',
        'promo_code',
        'discount_total',
        'tax_total',
        'grand_total',
        'refunded_total',
        'placed_at',
    ];

    protected $casts = [
        'is_paid' => 'boolean',
        'items_total' => 'float',
        'shipping_total' => 'float',
        'handling_total' => 'float',
        'platform_fee_total' => 'float',
        'discount_total' => 'float',
        'tax_total' => 'float',
        'grand_total' => 'float',
        'refunded_total' => 'float',
        'delivery_latitude' => 'float',
        'delivery_longitude' => 'float',
        'placed_at' => 'datetime',
        'payment_expires_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (EcommerceOrder $order) {
            $order->id ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function subOrders(): HasMany
    {
        return $this->hasMany(EcommerceSubOrder::class, 'ecommerce_order_id')->orderBy('id');
    }

    public function refundRequests(): HasMany
    {
        return $this->hasMany(EcommerceRefundRequest::class, 'ecommerce_order_id')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(EcommerceOrderEvent::class, 'ecommerce_order_id')->orderBy('id');
    }
}
