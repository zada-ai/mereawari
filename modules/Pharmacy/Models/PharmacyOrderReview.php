<?php

namespace Modules\Pharmacy\Models;

use App\Base\Uuid\UuidModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Pharmacy-Model-PharmacyOrderReview
 *
 * Customer store-level review for a completed pharmacy order.
 */
class PharmacyOrderReview extends Model
{
    use UuidModel;

    protected $table = 'pharmacy_order_reviews';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'pharmacy_order_id',
        'user_id',
        'pharmacy_store_id',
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
        return $this->belongsTo(PharmacyOrder::class, 'pharmacy_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(PharmacyStore::class, 'pharmacy_store_id');
    }

    public function itemRatings(): HasMany
    {
        return $this->hasMany(PharmacyOrderItemRating::class, 'pharmacy_order_review_id');
    }
}
