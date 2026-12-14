<?php

namespace App\Models\Driver\Cod;

use App\Base\Uuid\UuidModel;
use App\Models\Admin\Driver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Core-Model-DriverCodBalance
 *
 * Rolling COD outstanding balance and block state for a driver. One row per
 * driver (unique on driver_id) — shared across every delivery vertical.
 */
class DriverCodBalance extends Model
{
    use UuidModel;

    protected $table = 'driver_cod_balances';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'driver_id',
        'city_id',
        'outstanding_amount',
        'lifetime_collected',
        'lifetime_remitted',
        'last_cod_at',
        'last_settlement_at',
        'cod_blocked_at',
    ];

    protected $casts = [
        'outstanding_amount' => 'float',
        'lifetime_collected' => 'float',
        'lifetime_remitted' => 'float',
        'last_cod_at' => 'datetime',
        'last_settlement_at' => 'datetime',
        'cod_blocked_at' => 'datetime',
    ];

    /** Driver this COD balance tracks. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    /** True when the driver is blocked from taking further COD orders. */
    public function isBlocked(): bool
    {
        return $this->cod_blocked_at !== null;
    }
}
