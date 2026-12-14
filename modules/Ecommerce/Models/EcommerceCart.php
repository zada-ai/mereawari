<?php

namespace Modules\Ecommerce\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Ecommerce-Model-EcommerceCart
 *
 * One cart per customer; lines from many sellers share it.
 */
class EcommerceCart extends Model
{
    protected $table = 'ecommerce_carts';

    protected $fillable = ['user_id', 'promo_code'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(EcommerceCartItem::class, 'ecommerce_cart_id')->orderBy('id');
    }
}
