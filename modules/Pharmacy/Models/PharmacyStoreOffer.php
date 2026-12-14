<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyStoreOffer
 *
 * Store-facing offer wrapper that surfaces an active promo code window.
 */
class PharmacyStoreOffer extends Model
{
    protected $table = 'pharmacy_store_offers';

    protected $fillable = [
        'pharmacy_store_id',
        'pharmacy_promo_code_id',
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
        return $this->belongsTo(PharmacyStore::class, 'pharmacy_store_id');
    }

    /** Underlying promo code powering this offer. */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PharmacyPromoCode::class, 'pharmacy_promo_code_id');
    }

    /** Restrict to offers that are active, dated, and backed by an active promo. */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('active', true)
            ->whereNotNull('pharmacy_promo_code_id')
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
