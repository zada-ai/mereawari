<?php

namespace Modules\Pharmacy\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyPromoCodeUsage
 *
 * Redemption record of a promo code against a pharmacy order.
 */
class PharmacyPromoCodeUsage extends Model
{
    protected $table = 'pharmacy_promo_code_usages';

    protected $fillable = [
        'promo_code_id',
        'user_id',
        'pharmacy_order_id',
        'discount_applied',
    ];

    protected $casts = [
        'discount_applied' => 'float',
    ];

    /** Promo code that was redeemed. */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PharmacyPromoCode::class, 'promo_code_id');
    }

    /** User who redeemed the promo. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Order the discount was applied to. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PharmacyOrder::class, 'pharmacy_order_id');
    }
}
