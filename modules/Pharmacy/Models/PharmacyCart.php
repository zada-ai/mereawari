<?php

namespace Modules\Pharmacy\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Pharmacy-Model-PharmacyCart
 *
 * Per-user shopping cart bound to a single pharmacy store.
 */
class PharmacyCart extends Model
{
    protected $table = 'pharmacy_carts';

    protected $fillable = [
        'user_id',
        'pharmacy_store_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(PharmacyStore::class, 'pharmacy_store_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PharmacyCartItem::class, 'pharmacy_cart_id');
    }
}
