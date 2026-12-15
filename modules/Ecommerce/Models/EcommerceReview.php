<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @group Ecommerce-Model-EcommerceReview
 */
class EcommerceReview extends Model
{
    public const PUBLISHED = 'published';

    public const FLAGGED = 'flagged';

    public const HIDDEN = 'hidden';

    protected $table = 'ecommerce_reviews';

    protected $fillable = [
        'ecommerce_sub_order_item_id', 'ecommerce_product_id', 'ecommerce_store_id', 'user_id', 'rating', 'title', 'body', 'photos',
        'status', 'hidden_reason', 'hidden_by', 'report_count', 'edited_at',
    ];

    protected $casts = ['photos' => 'array', 'rating' => 'integer', 'edited_at' => 'datetime'];

    public function reply(): HasOne
    {
        return $this->hasOne(EcommerceReviewReply::class, 'ecommerce_review_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(EcommerceProduct::class, 'ecommerce_product_id')->withTrashed();
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(EcommerceSubOrderItem::class, 'ecommerce_sub_order_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}
