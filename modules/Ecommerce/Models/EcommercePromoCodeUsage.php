<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcommercePromoCodeUsage extends Model
{
    protected $table = 'ecommerce_promo_code_usages';

    protected $guarded = [];

    protected $casts = ['discount_applied' => 'float'];

    public function promo(): BelongsTo
    {
        return $this->belongsTo(EcommercePromoCode::class, 'ecommerce_promo_code_id');
    }
}
