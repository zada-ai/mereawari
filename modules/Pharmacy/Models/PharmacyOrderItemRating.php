<?php

namespace Modules\Pharmacy\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyOrderItemRating
 *
 * Per-item rating nested under a pharmacy order review.
 */
class PharmacyOrderItemRating extends Model
{
    use UuidModel;

    protected $table = 'pharmacy_order_item_ratings';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'pharmacy_order_review_id',
        'pharmacy_order_item_id',
        'pharmacy_product_id',
        'rating',
        'comment',
    ];

    protected $casts = [
        'rating' => 'integer',
    ];

    public function review(): BelongsTo
    {
        return $this->belongsTo(PharmacyOrderReview::class, 'pharmacy_order_review_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(PharmacyOrderItem::class, 'pharmacy_order_item_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(PharmacyProduct::class, 'pharmacy_product_id');
    }
}
