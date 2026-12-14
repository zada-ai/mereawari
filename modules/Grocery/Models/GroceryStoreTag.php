<?php

namespace Modules\Grocery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @group Grocery-Model-GroceryStoreTag
 *
 * Global tag taxonomy (e.g. Organic, Bakery, Dairy) used to categorize grocery stores for browsing.
 */
class GroceryStoreTag extends Model
{
    protected $table = 'grocery_store_tags';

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
        return $this->belongsToMany(GroceryStore::class, 'grocery_store_tag_pivot', 'grocery_store_tag_id', 'grocery_store_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/grocery/store-tags/'.$this->image) : null;
    }
}
