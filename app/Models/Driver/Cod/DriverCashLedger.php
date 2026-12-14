<?php

namespace App\Models\Driver\Cod;

use App\Base\Uuid\UuidModel;
use App\Models\Admin\Driver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\Grocery\Models\GroceryOrder;

/**
 * @group Core-Model-DriverCashLedger
 *
 * Immutable ledger entry tracking driver COD payable increases and decreases.
 * Shared across every delivery vertical (Food, Grocery, ...) — a driver has one
 * cash balance, not one per vertical.
 */
class DriverCashLedger extends Model
{
    use UuidModel;

    public const TYPE_COD_COLLECTED = 'cod_collected';

    public const TYPE_EARNING_RETAINED = 'earning_retained';

    public const TYPE_REMITTANCE_DUE = 'remittance_due';

    public const TYPE_SETTLEMENT_PAYMENT = 'settlement_payment';

    public const TYPE_WALLET_OFFSET = 'wallet_offset';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_REVERSAL = 'reversal';

    public const TYPE_DISPUTE_HOLD = 'dispute_hold';

    public const TYPE_DISPUTE_RELEASE = 'dispute_release';

    public const DIR_INCREASE = 'increase_payable';

    public const DIR_DECREASE = 'decrease_payable';

    protected $table = 'driver_cash_ledger';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'driver_id',
        'food_order_id',
        'grocery_order_id',
        'pharmacy_order_id',
        'courier_order_id',
        'request_id',
        'settlement_id',
        'entry_type',
        'direction',
        'amount',
        'currency',
        'balance_after',
        'idempotency_key',
        'meta',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'float',
        'balance_after' => 'float',
        'meta' => 'array',
    ];

    protected $appends = [
        'converted_created_at',
    ];

    /**
     * Formatted created_at converted to the authenticated user's timezone.
     */
    public function getConvertedCreatedAtAttribute(): ?string
    {
        if ($this->created_at === null) {
            return null;
        }

        $timezone = auth()->user()?->timezone ?: config('app.timezone');

        return Carbon::parse($this->created_at)->setTimezone($timezone)->format('jS M h:i A');
    }

    /** Driver this ledger entry belongs to. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    /** Food order linked to this cash movement, when applicable. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(FoodOrder::class, 'food_order_id');
    }

    /** Grocery order linked to this cash movement, when applicable. */
    public function groceryOrder(): BelongsTo
    {
        return $this->belongsTo(GroceryOrder::class, 'grocery_order_id');
    }

    /** Pharmacy order linked to this cash movement, when applicable. */
    public function pharmacyOrder(): BelongsTo
    {
        return $this->belongsTo(\Modules\Pharmacy\Models\PharmacyOrder::class, 'pharmacy_order_id');
    }

    /** Settlement that recorded or cleared this entry, when applicable. */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DriverSettlement::class, 'settlement_id');
    }
}
