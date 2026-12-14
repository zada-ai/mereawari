<?php

namespace Modules\FoodDelivery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodPromoCodeUsage
 *
 * Redemption record of a promo code against a food order.
 */
class FoodPromoCodeUsage extends Model
{
    protected $table = 'food_promo_code_usages';

    protected $fillable = [
        'promo_code_id',
        'user_id',
        'food_order_id',
        'discount_applied',
    ];

    protected $casts = [
        'discount_applied' => 'float',
    ];

    /** Promo code that was redeemed. */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(FoodPromoCode::class, 'promo_code_id');
    }

    /** User who redeemed the promo. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Order the discount was applied to. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(FoodOrder::class, 'food_order_id');
    }
}
