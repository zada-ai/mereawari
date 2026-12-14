<?php

namespace Modules\FoodDelivery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodOrderItemRating
 *
 * Per-item rating nested under a food order review.
 */
class FoodOrderItemRating extends Model
{
    use UuidModel;

    protected $table = 'food_order_item_ratings';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'food_order_review_id',
        'food_order_item_id',
        'food_menu_item_id',
        'rating',
        'comment',
    ];

    protected $casts = [
        'rating' => 'integer',
    ];

    /** Parent order review this item rating belongs to. */
    public function review(): BelongsTo
    {
        return $this->belongsTo(FoodOrderReview::class, 'food_order_review_id');
    }

    /** Order line item that was rated. */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(FoodOrderItem::class, 'food_order_item_id');
    }

    /** Menu item that was rated. */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'food_menu_item_id');
    }
}
