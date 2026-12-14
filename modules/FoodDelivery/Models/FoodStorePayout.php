<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Food-Model-FoodStorePayout
 *
 * Store earnings payout batch for a period with status and snapshot.
 */
class FoodStorePayout extends Model
{
    protected $table = 'food_store_payouts';

    protected $fillable = [
        'food_store_id',
        'amount',
        'order_count',
        'status',
        'period_from',
        'period_to',
        'scheduled_at',
        'paid_at',
        'reference_no',
        'notes',
        'processed_by',
        'payout_snapshot',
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

    /** Store receiving this payout. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(FoodStore::class, 'food_store_id');
    }

    /** Orders included in this payout batch. */
    public function payoutOrders(): HasMany
    {
        return $this->hasMany(FoodStorePayoutOrder::class, 'food_store_payout_id');
    }
}
