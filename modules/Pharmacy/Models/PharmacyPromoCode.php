<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Pharmacy-Model-PharmacyPromoCode
 *
 * Discount promo code with usage limits and optional store scope.
 */
class PharmacyPromoCode extends Model
{
    protected $table = 'pharmacy_promo_codes';

    protected $fillable = [
        'code',
        'type',
        'value',
        'min_order_value',
        'max_discount_amount',
        'total_uses_limit',
        'per_user_limit',
        'store_id',
        'discount_target',
        'starts_at',
        'ends_at',
        'active',
    ];

    protected $casts = [
        'value' => 'float',
        'min_order_value' => 'float',
        'max_discount_amount' => 'float',
        'total_uses_limit' => 'integer',
        'per_user_limit' => 'integer',
        'active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    /** Store this promo is limited to, when store-scoped. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(PharmacyStore::class, 'store_id');
    }

    /** Redemption records for this promo code. */
    public function usages(): HasMany
    {
        return $this->hasMany(PharmacyPromoCodeUsage::class, 'promo_code_id');
    }

    /** Store offers advertising this promo code. */
    public function offers(): HasMany
    {
        return $this->hasMany(PharmacyStoreOffer::class, 'pharmacy_promo_code_id');
    }

    /** Products this promo is restricted to, when item-scoped. */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(
            PharmacyProduct::class,
            'pharmacy_promo_code_products',
            'promo_code_id',
            'pharmacy_product_id'
        );
    }

    /** Categories this promo is restricted to, when item-scoped. */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(
            PharmacyCategory::class,
            'pharmacy_promo_code_categories',
            'promo_code_id',
            'pharmacy_category_id'
        );
    }

    /** Whether this promo is restricted to specific products/categories. */
    public function hasItemScope(): bool
    {
        return $this->products()->exists() || $this->categories()->exists();
    }

    /** Restrict to promo codes that are active and within their schedule window. */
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

    /** Total number of times this promo has been redeemed. */
    public function totalUsesCount(): int
    {
        return $this->usages()->count();
    }

    /** Number of times a given user has redeemed this promo. */
    public function usesCountForUser(int $userId): int
    {
        return $this->usages()->where('user_id', $userId)->count();
    }
}
