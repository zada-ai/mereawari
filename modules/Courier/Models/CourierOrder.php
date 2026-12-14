<?php

namespace Modules\Courier\Models;

use App\Base\Uuid\UuidModel;
use App\Models\Admin\Driver;
use App\Models\Request\Request;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Modules\Courier\Enums\CourierOrderStatus;

/**
 * @group Courier-Model-CourierOrder
 *
 * Courier job header: status, dispatch/claim state, pricing breakdown and payment.
 */
class CourierOrder extends Model
{
    use UuidModel;

    protected $table = 'courier_orders';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'user_id', 'created_by_admin_id', 'request_id', 'zone_id', 'vehicle_type_id',
        'order_no', 'client_token', 'status', 'channel', 'dispatch_mode', 'service_level', 'scheduled_at',
        'claimed_by_driver_id', 'claimed_at', 'pool_expires_at', 'pool_widen_at', 'pool_radius_km', 'pickup_lat', 'pickup_lng',
        'distance_km', 'base_fare', 'distance_fare', 'extra_stop_fare', 'size_fare', 'surcharge',
        'discount', 'promo_code_id', 'promo_code', 'service_tax', 'total_price', 'driver_amount', 'platform_amount', 'callout_fee', 'cancellation_fee', 'cod_fee', 'tip_amount', 'tip_status', 'tip_paid_at', 'return_of_order_id', 'return_fee_status', 'return_fee_due', 'failure_review_status', 'failure_reviewed_by', 'failure_reviewed_at', 'failure_review_note', 'cod_payout_amount', 'cod_payout_status', 'cod_payout_due_at', 'cod_paid_out_at', 'cod_payout_note', 'partial_refund_amount', 'partial_refund_status', 'partial_refund_parcels', 'partial_refund_note', 'partial_refunded_at',
        'payment_method', 'payer', 'is_paid', 'cod_amount', 'cod_collected', 'declared_value',
        'source_type', 'source_id', 'leg', 'pool_window_minutes',
        'pod_requirements', 'settled_at', 'cancelled_at', 'cancelled_by', 'cancellation_reason_code', 'cancellation_note', 'user_rated', 'notes',
    ];

    protected $casts = [
        'is_paid' => 'boolean',
        'cod_collected' => 'boolean',
        'user_rated' => 'boolean',
        'pod_requirements' => 'array',
        'scheduled_at' => 'datetime',
        'claimed_at' => 'datetime',
        'failure_reviewed_at' => 'datetime',
        'pool_expires_at' => 'datetime',
        'pool_widen_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'settled_at' => 'datetime',
        'tip_paid_at' => 'datetime',
        'cod_payout_due_at' => 'datetime',
        'cod_paid_out_at' => 'datetime',
        'partial_refunded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Every job, whichever way it is created, gets its own shareable tracking secret.
        static::creating(function (self $order) {
            $order->tracking_token ??= Str::random(32);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class, 'request_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'claimed_by_driver_id');
    }

    /** The job this one is bringing parcels back for (null for an ordinary job). */
    public function returnOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'return_of_order_id');
    }

    /** Return jobs made for this one. */
    public function returnJobs(): HasMany
    {
        return $this->hasMany(self::class, 'return_of_order_id');
    }

    public function isReturnJob(): bool
    {
        return $this->return_of_order_id !== null;
    }

    public function rating(): HasOne
    {
        return $this->hasOne(CourierOrderRating::class, 'courier_order_id');
    }

    public function stops(): HasMany
    {
        return $this->hasMany(CourierStop::class, 'courier_order_id')->orderBy('sequence');
    }

    public function parcels(): HasMany
    {
        return $this->hasMany(CourierParcel::class, 'courier_order_id');
    }

    public function claimHistory(): HasMany
    {
        return $this->hasMany(CourierClaimHistory::class, 'courier_order_id');
    }

    public function statusEnum(): CourierOrderStatus
    {
        return CourierOrderStatus::from($this->status);
    }

    /** Job is visible in the driver pool and can still be claimed. */
    public function isClaimable(): bool
    {
        return $this->status === CourierOrderStatus::Pooled->value
            && $this->claimed_by_driver_id === null
            && ($this->pool_expires_at === null || $this->pool_expires_at->isFuture());
    }
}
