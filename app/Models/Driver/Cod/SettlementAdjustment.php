<?php

namespace App\Models\Driver\Cod;

use App\Base\Uuid\UuidModel;
use App\Models\Admin\Driver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Core-Model-SettlementAdjustment
 *
 * Manual COD balance adjustment linked to a driver and optional settlement.
 */
class SettlementAdjustment extends Model
{
    use UuidModel;

    protected $table = 'settlement_adjustments';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'driver_id',
        'settlement_id',
        'amount',
        'reason_code',
        'notes',
        'created_by',
        'ledger_id',
    ];

    protected $casts = [
        'amount' => 'float',
    ];

    /** Driver whose COD balance was adjusted. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    /** Settlement this adjustment is associated with, when applicable. */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DriverSettlement::class, 'settlement_id');
    }

    /** Ledger entry created for this adjustment. */
    public function ledger(): BelongsTo
    {
        return $this->belongsTo(DriverCashLedger::class, 'ledger_id');
    }
}
