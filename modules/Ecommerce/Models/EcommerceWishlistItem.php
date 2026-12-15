<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Ecommerce-Model-EcommerceWishlistItem
 *
 * A product a customer saved for later. Product-level (not a variant): the heart on a card cannot know a colour.
 */
class EcommerceWishlistItem extends Model
{
    protected $table = 'ecommerce_wishlist_items';

    protected $fillable = ['user_id', 'ecommerce_product_id'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(EcommerceProduct::class, 'ecommerce_product_id')->withTrashed();
    }
}
