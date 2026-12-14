<?php

namespace App\Models\Driver\Cod;

use App\Base\Uuid\UuidModel;
use App\Models\Admin\Driver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Core-Model-SettlementLog
 *
 * Audit log entry for driver settlement status and actor actions.
 */
class SettlementLog extends Model
{
    use UuidModel;

    protected $table = 'settlement_logs';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'settlement_id',
        'driver_id',
        'action',
        'actor_type',
        'actor_id',
        'payload',
    ];

    protected $casts = [
        'payload' => 'array',
    ];

    /** Settlement this log entry belongs to. */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DriverSettlement::class, 'settlement_id');
    }

    /** Driver associated with the logged settlement action. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }
}
