<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Food-Model-FoodPromoCode
 *
 * Discount promo code with usage limits and optional item/category scope.
 */
class FoodPromoCode extends Model
{
    protected $table = 'food_promo_codes';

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
        return $this->belongsTo(FoodStore::class, 'store_id');
    }

    /** Redemption records for this promo code. */
    public function usages(): HasMany
    {
        return $this->hasMany(FoodPromoCodeUsage::class, 'promo_code_id');
    }

    /** Store offers that surface this promo. */
    public function offers(): HasMany
    {
        return $this->hasMany(FoodStoreOffer::class, 'food_promo_code_id');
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

    /** Specific menu items this promo is restricted to. */
    public function menuItems(): BelongsToMany
    {
        return $this->belongsToMany(
            MenuItem::class,
            'food_promo_code_items',
            'promo_code_id',
            'food_menu_item_id'
        );
    }

    /** Menu categories this promo is restricted to. */
    public function menuCategories(): BelongsToMany
    {
        return $this->belongsToMany(
            MenuCategory::class,
            'food_promo_code_categories',
            'promo_code_id',
            'food_menu_category_id'
        );
    }

    /** True when this code has item/category restrictions. */
    public function hasItemScope(): bool
    {
        return $this->menuItems()->exists() || $this->menuCategories()->exists();
    }
}
