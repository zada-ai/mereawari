<?php

namespace App\Models\Driver\Cod;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Core-Model-SettlementTransaction
 *
 * Payment transaction recorded against a driver COD settlement.
 */
class SettlementTransaction extends Model
{
    use UuidModel;

    protected $table = 'settlement_transactions';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'settlement_id',
        'amount',
        'method',
        'external_ref',
        'meta',
    ];

    protected $casts = [
        'amount' => 'float',
        'meta' => 'array',
    ];

    /** Parent driver settlement this payment belongs to. */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DriverSettlement::class, 'settlement_id');
    }
}
