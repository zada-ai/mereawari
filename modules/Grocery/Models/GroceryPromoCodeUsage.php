<?php

namespace Modules\Grocery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Grocery-Model-GroceryPromoCodeUsage
 *
 * Redemption record of a promo code against a grocery order.
 */
class GroceryPromoCodeUsage extends Model
{
    protected $table = 'grocery_promo_code_usages';

    protected $fillable = [
        'promo_code_id',
        'user_id',
        'grocery_order_id',
        'discount_applied',
    ];

    protected $casts = [
        'discount_applied' => 'float',
    ];

    /** Promo code that was redeemed. */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(GroceryPromoCode::class, 'promo_code_id');
    }

    /** User who redeemed the promo. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Order the discount was applied to. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(GroceryOrder::class, 'grocery_order_id');
    }
}
