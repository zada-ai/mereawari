<?php

namespace Modules\Grocery\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @group Grocery-Model-GroceryBanner
 *
 * Promotional home-screen banner with optional deep-link target.
 */
class GroceryBanner extends Model
{
    protected $table = 'grocery_banners';

    protected $fillable = [
        'title',
        'image',
        'link_type',
        'link_target',
        'sort_order',
        'active',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'active' => 'boolean',
        'sort_order' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    protected $appends = [
        'image_url',
    ];

    /** Restrict to banners that are active and within their schedule window. */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('active', true)
            ->where(function (Builder $q) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function (Builder $q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            });
    }

    /** Public URL for the banner image. */
    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/grocery/banners/'.$this->image) : null;
    }
}
