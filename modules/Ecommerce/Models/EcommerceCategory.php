<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Ecommerce-Model-EcommerceCategory
 *
 * Marketplace-wide category (owned by the platform, shared by every seller). Carries the
 * commission and return rules that apply to products listed under it.
 */
class EcommerceCategory extends Model
{
    use SoftDeletes;

    protected $table = 'ecommerce_categories';

    protected $fillable = [
        'parent_id',
        'name',
        'image',
        'sort_order',
        'active',
        'commission_percent',
        'return_window_days',
        'is_returnable',
    ];

    protected $casts = [
        'active' => 'boolean',
        'is_returnable' => 'boolean',
        'commission_percent' => 'float',
        'return_window_days' => 'integer',
    ];

    protected $appends = ['image_url'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    public function products(): HasMany
    {
        return $this->hasMany(EcommerceProduct::class, 'ecommerce_category_id')->orderBy('sort_order');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/ecommerce/categories/'.$this->image) : null;
    }

    /** Commission % for this category, walking up to the parent, then the global setting. */
    public function effectiveCommissionPercent(): float
    {
        $node = $this;
        $guard = 0;
        while ($node && $guard++ < 10) {
            if ($node->commission_percent !== null) {
                return (float) $node->commission_percent;
            }
            $node = $node->parent;
        }

        return (float) (get_settings('ecommerce_default_commission_percent') ?: 0);
    }

    /** Return window in days (category > parent > global setting). */
    public function effectiveReturnWindowDays(): int
    {
        $node = $this;
        $guard = 0;
        while ($node && $guard++ < 10) {
            if ($node->return_window_days !== null) {
                return (int) $node->return_window_days;
            }
            $node = $node->parent;
        }

        return (int) (get_settings('ecommerce_default_return_window_days') ?: 7);
    }

    /** A category is non-returnable if it or any ancestor is flagged so. */
    public function effectiveIsReturnable(): bool
    {
        $node = $this;
        $guard = 0;
        while ($node && $guard++ < 10) {
            if (! $node->is_returnable) {
                return false;
            }
            $node = $node->parent;
        }

        return true;
    }
}
