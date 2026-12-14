<?php

namespace Modules\Grocery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Grocery-Model-GroceryCart
 *
 * Per-user shopping cart bound to a single grocery store.
 */
class GroceryCart extends Model
{
    protected $table = 'grocery_carts';

    protected $fillable = [
        'user_id',
        'grocery_store_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(GroceryStore::class, 'grocery_store_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GroceryCartItem::class, 'grocery_cart_id');
    }
}
