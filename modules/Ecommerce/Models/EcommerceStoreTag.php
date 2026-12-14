<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @group Ecommerce-Model-EcommerceStoreTag
 *
 * Global tag taxonomy (e.g. Organic, Bakery, Dairy) used to categorize ecommerce stores for browsing.
 */
class EcommerceStoreTag extends Model
{
    protected $table = 'ecommerce_store_tags';

    protected $fillable = [
        'name',
        'image',
        'active',
        'sort_order',
    ];

    protected $casts = [
        'active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected $appends = ['image_url'];

    /** Stores tagged with this tag. */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(EcommerceStore::class, 'ecommerce_store_tag_pivot', 'ecommerce_store_tag_id', 'ecommerce_store_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/ecommerce/store-tags/'.$this->image) : null;
    }
}
