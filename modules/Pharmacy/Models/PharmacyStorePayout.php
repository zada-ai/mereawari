<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Pharmacy-Model-PharmacyStorePayout
 *
 * Store earnings payout batch for a period with status and snapshot.
 */
class PharmacyStorePayout extends Model
{
    protected $table = 'pharmacy_store_payouts';

    protected $fillable = [
        'pharmacy_store_id',
        'amount',
        'order_count',
        'status',
        'period_from',
        'period_to',
        'scheduled_at',
        'paid_at',
        'reference_no',
        'processed_by',
        'payout_snapshot',
        'notes',
    ];

    protected $casts = [
        'amount' => 'float',
        'order_count' => 'integer',
        'period_from' => 'date',
        'period_to' => 'date',
        'scheduled_at' => 'datetime',
        'paid_at' => 'datetime',
        'payout_snapshot' => 'array',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(PharmacyStore::class, 'pharmacy_store_id');
    }

    public function payoutOrders(): HasMany
    {
        return $this->hasMany(PharmacyStorePayoutOrder::class, 'pharmacy_store_payout_id');
    }
}
