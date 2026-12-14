<?php

namespace Modules\Grocery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Grocery-Model-GroceryStorePayout
 *
 * Store earnings payout batch for a period with status and snapshot.
 */
class GroceryStorePayout extends Model
{
    protected $table = 'grocery_store_payouts';

    protected $fillable = [
        'grocery_store_id',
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
        return $this->belongsTo(GroceryStore::class, 'grocery_store_id');
    }

    public function payoutOrders(): HasMany
    {
        return $this->hasMany(GroceryStorePayoutOrder::class, 'grocery_store_payout_id');
    }
}
