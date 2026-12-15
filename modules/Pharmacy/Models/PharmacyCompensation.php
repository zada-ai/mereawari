<?php

namespace Modules\Pharmacy\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyCompensation
 *
 * Compensation credit owed to a driver or store after a cancellation.
 */
class PharmacyCompensation extends Model
{
    use UuidModel;

    protected $table = 'pharmacy_compensations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'pharmacy_order_id',
        'pharmacy_order_cancellation_id',
        'party',
        'party_id',
        'amount',
        'status',
        'remarks',
        'credited_at',
        'meta',
    ];

    protected $casts = [
        'amount' => 'float',
        'credited_at' => 'datetime',
        'meta' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PharmacyOrder::class, 'pharmacy_order_id');
    }

    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(PharmacyOrderCancellation::class, 'pharmacy_order_cancellation_id');
    }
}
