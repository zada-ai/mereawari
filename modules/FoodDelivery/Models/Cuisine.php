<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Food-Model-Cuisine
 *
 * Cuisine taxonomy tag used to categorize food stores.
 */
class Cuisine extends Model
{
    protected $table = 'food_cuisines';

    protected $fillable = [
        'name',
        'image',
        'active',
        'sort_order',
        'translation_dataset',
    ];

    protected $casts = [
        'active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected $appends = [
        'image_url',
    ];

    /** Localized name translations for this cuisine. */
    public function translations(): HasMany
    {
        return $this->hasMany(CuisineTranslation::class, 'food_cuisine_id');
    }

    /** Stores tagged with this cuisine. */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(FoodStore::class, 'food_store_cuisine', 'food_cuisine_id', 'food_store_id');
    }

    /** Public URL for the cuisine image. */
    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        return asset('storage/uploads/food/cuisines/'.$this->image);
    }
}
