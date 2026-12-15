<?php

namespace Modules\FoodDelivery\Models;

use App\Base\Uuid\UuidModel;
use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Request\Request;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\FoodDelivery\Enums\FoodOrderChannel;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Enums\FoodPaymentMethod;

/**
 * @group Food-Model-FoodOrder
 *
 * Customer food order header with status, pricing, and delivery linkage.
 */
class FoodOrder extends Model
{
    use UuidModel;

    protected $table = 'food_orders';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'food_store_id',
        'request_id',
        'driver_search_attempts',
        'driver_search_exhausted_at',
        'skipped_driver_ids',
        'order_no',
        'status',
        'order_channel',
        'order_type',
        'table_number',
        'customer_name',
        'customer_mobile',
        'placed_by_user_id',
        'delivery_lat',
        'delivery_lng',
        'delivery_address',
        'base_price',
        'total_price',
        'delivery_fee',
        'service_tax',
        'discount',
        'discount_type',
        'convenience_fee',
        'convenience_fee_type',
        'cancellation_fee',
        'store_price',
        'admin_commission_amount',
        'promo_discount_amount',
        'offer_discount_amount',
        'store_net_amount',
        'delivery_fee_platform_amount',
        'delivery_fee_driver_amount',
        'payment_opt',
        'payment_method',
        'is_paid',
        'refund_status',
        'refunded_at',
        'otp',
        'is_payout',
        'food_store_payout_id',
        'settlement_finalized_at',
        'promo_id',
        'notes',
        'cancelled_at',
        'cancellation_stage',
        'cancellation_reason_code',
        'user_rated',
        'rated_at',
    ];

    protected $casts = [
        'delivery_lat' => 'float',
        'delivery_lng' => 'float',
        'base_price' => 'float',
        'total_price' => 'float',
        'delivery_fee' => 'float',
        'service_tax' => 'float',
        'discount' => 'float',
        'convenience_fee' => 'float',
        'cancellation_fee' => 'float',
        'store_price' => 'float',
        'admin_commission_amount' => 'float',
        'promo_discount_amount' => 'float',
        'offer_discount_amount' => 'float',
        'store_net_amount' => 'float',
        'delivery_fee_platform_amount' => 'float',
        'delivery_fee_driver_amount' => 'float',
        'payment_opt' => 'integer',
        'driver_search_attempts' => 'integer',
        'driver_search_exhausted_at' => 'datetime',
        'skipped_driver_ids' => 'array',
        'is_paid' => 'boolean',
        'refunded_at' => 'datetime',
        'is_payout' => 'boolean',
        'settlement_finalized_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'user_rated' => 'boolean',
        'rated_at' => 'datetime',
        'status' => FoodOrderStatus::class,
        'order_channel' => FoodOrderChannel::class,
        'order_type' => FoodOrderType::class,
        'payment_method' => FoodPaymentMethod::class,
    ];

    /** Customer who placed the order. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Store fulfilling this order. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(FoodStore::class, 'food_store_id');
    }

    /** Linked delivery trip request, when assigned. */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Request::class, 'request_id');
    }

    /** Driver cash remittance ledger entry for this order, if any. */
    public function cashLedgerRemittance(): HasOne
    {
        return $this->hasOne(DriverCashLedger::class, 'food_order_id')
            ->where('entry_type', DriverCashLedger::TYPE_REMITTANCE_DUE);
    }

    /** User who placed the order on behalf of the customer (e.g. staff). */
    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by_user_id')->withTrashed();
    }

    /** Line items on this order. */
    public function items(): HasMany
    {
        return $this->hasMany(FoodOrderItem::class, 'food_order_id');
    }

    /** Customer review for this order, if submitted. */
    public function review(): HasOne
    {
        return $this->hasOne(FoodOrderReview::class, 'food_order_id');
    }

    /** Cancellation records for this order. */
    public function cancellations(): HasMany
    {
        return $this->hasMany(FoodOrderCancellation::class, 'food_order_id');
    }

    /** Whether the order can still be cancelled in its current status. */
    public function isCancellable(): bool
    {
        if (! $this->status || $this->status->isCancelled() || $this->status->isTerminal()) {
            return false;
        }

        if (in_array($this->status, [
            FoodOrderStatus::PickedUp,
            FoodOrderStatus::Delivered,
            FoodOrderStatus::Rated,
        ], true)) {
            return false;
        }

        return in_array($this->status, [
            FoodOrderStatus::PendingPayment,
            FoodOrderStatus::Placed,
            FoodOrderStatus::StoreAccepted,
            FoodOrderStatus::Preparing,
            FoodOrderStatus::ReadyForPickup,
            FoodOrderStatus::DriverAssigned,
        ], true);
    }
}
