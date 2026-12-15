<?php

namespace Modules\FoodDelivery\Models;

use App\Base\Uuid\UuidModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Food-Model-FoodOrderReview
 *
 * Customer store-level review for a completed food order.
 */
class FoodOrderReview extends Model
{
    use UuidModel;

    protected $table = 'food_order_reviews';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'food_order_id',
        'user_id',
        'food_store_id',
        'store_rating',
        'store_comment',
        'skipped',
        'submitted_at',
    ];

    protected $casts = [
        'store_rating' => 'integer',
        'skipped' => 'boolean',
        'submitted_at' => 'datetime',
    ];

    /** Order being reviewed. */
    public function order(): BelongsTo
    {
        return $this->belongsTo(FoodOrder::class, 'food_order_id');
    }

    /** Customer who left the review. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Store that was rated. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(FoodStore::class, 'food_store_id');
    }

    /** Per-item ratings submitted with this review. */
    public function itemRatings(): HasMany
    {
        return $this->hasMany(FoodOrderItemRating::class, 'food_order_review_id');
    }
}
