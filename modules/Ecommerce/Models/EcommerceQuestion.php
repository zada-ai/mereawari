<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Ecommerce-Model-EcommerceQuestion
 */
class EcommerceQuestion extends Model
{
    protected $table = 'ecommerce_questions';

    protected $fillable = ['ecommerce_product_id', 'ecommerce_store_id', 'user_id', 'question', 'answer', 'answered_at', 'status'];

    protected $casts = ['answered_at' => 'datetime'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(EcommerceProduct::class, 'ecommerce_product_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}
