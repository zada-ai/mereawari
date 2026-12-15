<?php

namespace Modules\Grocery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Grocery-Model-GroceryOrderItemRating
 *
 * Per-item rating nested under a grocery order review.
 */
class GroceryOrderItemRating extends Model
{
    use UuidModel;

    protected $table = 'grocery_order_item_ratings';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'grocery_order_review_id',
        'grocery_order_item_id',
        'grocery_product_id',
        'rating',
        'comment',
    ];

    protected $casts = [
        'rating' => 'integer',
    ];

    public function review(): BelongsTo
    {
        return $this->belongsTo(GroceryOrderReview::class, 'grocery_order_review_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(GroceryOrderItem::class, 'grocery_order_item_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(GroceryProduct::class, 'grocery_product_id');
    }
}
