<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodStoreOffer
 *
 * Store-facing offer wrapper that surfaces an active promo code window.
 */
class FoodStoreOffer extends Model
{
    protected $table = 'food_store_offers';

    protected $fillable = [
        'food_store_id',
        'food_promo_code_id',
        'title',
        'description',
        'discount_type',
        'discount_value',
        'min_order_value',
        'starts_at',
        'ends_at',
        'active',
    ];

    protected $casts = [
        'discount_value' => 'float',
        'min_order_value' => 'float',
        'active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    /** Store this offer belongs to. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(FoodStore::class, 'food_store_id');
    }

    /** Underlying promo code powering this offer. */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(FoodPromoCode::class, 'food_promo_code_id');
    }

    /** Restrict to offers that are active, dated, and backed by an active promo. */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('active', true)
            ->whereNotNull('food_promo_code_id')
            ->whereHas('promoCode', function (Builder $q) {
                $q->active();
            })
            ->where(function (Builder $q) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function (Builder $q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            });
    }
}
