<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EcommercePromoCode extends Model
{
    protected $table = 'ecommerce_promo_codes';

    protected $guarded = [];

    protected $casts = [
        'value' => 'float',
        'min_order_value' => 'float',
        'max_discount_amount' => 'float',
        'total_uses_limit' => 'integer',
        'per_user_limit' => 'integer',
        'active' => 'boolean',
        'show_as_offer' => 'boolean',
        'created_by_seller' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    /** Switched on, started and not ended. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(EcommerceStore::class, 'ecommerce_store_id');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(EcommerceProduct::class, 'ecommerce_promo_code_products', 'ecommerce_promo_code_id', 'ecommerce_product_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(EcommerceCategory::class, 'ecommerce_promo_code_categories', 'ecommerce_promo_code_id', 'ecommerce_category_id');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(EcommercePromoCodeUsage::class, 'ecommerce_promo_code_id');
    }

    public function totalUsesCount(): int
    {
        return $this->usages()->count();
    }

    public function usesCountForUser(int $userId): int
    {
        return $this->usages()->where('user_id', $userId)->count();
    }
}
