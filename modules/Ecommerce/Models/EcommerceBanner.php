<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @group Ecommerce-Model-EcommerceBanner
 *
 * Promotional home-screen banner with optional deep-link target.
 */
class EcommerceBanner extends Model
{
    public const PLACEMENT_HERO = 'hero';

    public const PLACEMENT_PROMO = 'promo';

    public const PLACEMENTS = [self::PLACEMENT_HERO, self::PLACEMENT_PROMO];

    protected $table = 'ecommerce_banners';

    protected $fillable = [
        'title',
        'image',
        'link_type',
        'link_target',
        'placement',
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
        return $this->image ? asset('storage/uploads/ecommerce/banners/'.$this->image) : null;
    }
}
