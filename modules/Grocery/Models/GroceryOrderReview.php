<?php

namespace Modules\Grocery\Models;

use App\Base\Uuid\UuidModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Grocery-Model-GroceryOrderReview
 *
 * Customer store-level review for a completed grocery order.
 */
class GroceryOrderReview extends Model
{
    use UuidModel;

    protected $table = 'grocery_order_reviews';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'grocery_order_id',
        'user_id',
        'grocery_store_id',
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(GroceryOrder::class, 'grocery_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(GroceryStore::class, 'grocery_store_id');
    }

    public function itemRatings(): HasMany
    {
        return $this->hasMany(GroceryOrderItemRating::class, 'grocery_order_review_id');
    }
}
