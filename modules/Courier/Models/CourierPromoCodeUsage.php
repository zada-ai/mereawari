<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Courier-Model-CourierPromoCodeUsage
 */
class CourierPromoCodeUsage extends Model
{
    protected $table = 'courier_promo_code_usages';

    protected $fillable = ['promo_code_id', 'user_id', 'courier_order_id', 'discount_applied', 'released_at'];

    protected $casts = ['discount_applied' => 'float', 'released_at' => 'datetime'];

    public function promo(): BelongsTo
    {
        return $this->belongsTo(CourierPromoCode::class, 'promo_code_id');
    }
}
