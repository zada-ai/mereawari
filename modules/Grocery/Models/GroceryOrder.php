<?php

namespace Modules\Grocery\Models;

use App\Base\Uuid\UuidModel;
use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Request\Request;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Grocery\Enums\GroceryOrderChannel;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Enums\GroceryOrderType;
use Modules\Grocery\Enums\GroceryPaymentMethod;

/**
 * @group Grocery-Model-GroceryOrder
 *
 * Customer grocery order header with status, pricing, and delivery linkage.
 */
class GroceryOrder extends Model
{
    use UuidModel;

    protected $table = 'grocery_orders';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'grocery_store_id',
        'request_id',
        'driver_search_attempts',
        'driver_search_exhausted_at',
        'skipped_driver_ids',
        'order_no',
        'status',
        'type',
        'channel',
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
        'store_net_amount',
        'delivery_fee_platform_amount',
        'delivery_fee_driver_amount',
        'payment_method',
        'is_paid',
        'refund_status',
        'refunded_at',
        'otp',
        'is_payout',
        'grocery_store_payout_id',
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
        'store_net_amount' => 'float',
        'delivery_fee_platform_amount' => 'float',
        'delivery_fee_driver_amount' => 'float',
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
        'status' => GroceryOrderStatus::class,
        'channel' => GroceryOrderChannel::class,
        'type' => GroceryOrderType::class,
        'payment_method' => GroceryPaymentMethod::class,
    ];

    /** Customer who placed the order. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Store fulfilling this order. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(GroceryStore::class, 'grocery_store_id');
    }

    /** Linked delivery trip request, when assigned. */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Request::class, 'request_id');
    }

    /** Driver cash remittance ledger entry for this order, if any. */
    public function cashLedgerRemittance(): HasOne
    {
        return $this->hasOne(DriverCashLedger::class, 'grocery_order_id')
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
        return $this->hasMany(GroceryOrderItem::class, 'grocery_order_id');
    }

    /** Customer review for this order, if submitted. */
    public function review(): HasOne
    {
        return $this->hasOne(GroceryOrderReview::class, 'grocery_order_id');
    }

    /** Cancellation records for this order. */
    public function cancellations(): HasMany
    {
        return $this->hasMany(GroceryOrderCancellation::class, 'grocery_order_id');
    }

    /** Whether the order can still be cancelled in its current status. */
    public function isCancellable(): bool
    {
        if (! $this->status || $this->status->isCancelled() || $this->status->isTerminal()) {
            return false;
        }

        return in_array($this->status, [
            GroceryOrderStatus::PendingPayment,
            GroceryOrderStatus::Placed,
            GroceryOrderStatus::StoreAccepted,
            GroceryOrderStatus::Picking,
            GroceryOrderStatus::Packed,
            GroceryOrderStatus::ReadyForPickup,
            GroceryOrderStatus::DriverAssigned,
        ], true);
    }
}
