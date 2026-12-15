<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @group Pharmacy-Model-PharmacyStoreTag
 *
 * Global tag taxonomy (e.g. Organic, Bakery, Dairy) used to categorize pharmacy stores for browsing.
 */
class PharmacyStoreTag extends Model
{
    protected $table = 'pharmacy_store_tags';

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
        return $this->belongsToMany(PharmacyStore::class, 'pharmacy_store_tag_pivot', 'pharmacy_store_tag_id', 'pharmacy_store_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/pharmacy/store-tags/'.$this->image) : null;
    }
}
