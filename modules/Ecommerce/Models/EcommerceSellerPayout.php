<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Ecommerce-Model-EcommerceSellerPayout
 */
class EcommerceSellerPayout extends Model
{
    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    protected $table = 'ecommerce_seller_payouts';

    protected $fillable = ['payout_no', 'ecommerce_store_id', 'amount', 'entry_count', 'status', 'reference_no', 'notes', 'payout_snapshot', 'processed_by', 'paid_at'];

    protected $casts = ['amount' => 'float', 'payout_snapshot' => 'array', 'paid_at' => 'datetime'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(EcommerceStore::class, 'ecommerce_store_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(EcommerceSellerLedgerEntry::class, 'payout_id');
    }
}
