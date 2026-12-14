<?php

namespace Modules\FoodDelivery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Food-Model-FoodCart
 *
 * Per-user shopping cart bound to a single food store.
 */
class FoodCart extends Model
{
    protected $table = 'food_carts';

    protected $fillable = [
        'user_id',
        'food_store_id',
    ];

    /** Customer who owns this cart. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Store the cart items are ordered from. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(FoodStore::class, 'food_store_id');
    }

    /** Line items currently in the cart. */
    public function items(): HasMany
    {
        return $this->hasMany(FoodCartItem::class, 'food_cart_id');
    }
}
