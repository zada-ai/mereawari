<?php

namespace App\Models\Driver\Cod;

use App\Base\Uuid\UuidModel;
use App\Models\Admin\Driver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Core-Model-DriverSettlement
 *
 * Driver COD remittance settlement request with status and payment method.
 * Shared across every delivery vertical.
 */
class DriverSettlement extends Model
{
    use UuidModel;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const METHOD_CASH_OFFICE = 'cash_office';

    public const METHOD_BANK_TRANSFER = 'bank_transfer';

    public const METHOD_UPI = 'upi';

    public const METHOD_WALLET_ADJUST = 'wallet_adjust';

    public const METHOD_AUTO_WALLET_DEDUCT = 'auto_wallet_deduct';

    protected $table = 'driver_settlements';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'reference_no',
        'driver_id',
        'amount',
        'method',
        'status',
        'period_from',
        'period_to',
        'paid_at',
        'submitted_at',
        'verified_by',
        'verified_at',
        'rejected_reason',
        'admin_notes',
        'driver_notes',
        'external_ref',
        'attachment_path',
        'idempotency_key',
    ];

    protected $casts = [
        'amount' => 'float',
        'period_from' => 'datetime',
        'period_to' => 'datetime',
        'paid_at' => 'datetime',
        'submitted_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    /** Driver remitting COD for this settlement. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    /** Cash ledger entries tied to this settlement. */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(DriverCashLedger::class, 'settlement_id');
    }

    /** Payment transactions recorded against this settlement. */
    public function transactions(): HasMany
    {
        return $this->hasMany(SettlementTransaction::class, 'settlement_id');
    }

    /** Audit log of settlement actions. */
    public function logs(): HasMany
    {
        return $this->hasMany(SettlementLog::class, 'settlement_id');
    }
}
