<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Ecommerce-Model-EcommerceProduct
 *
 * A marketplace listing. What a customer buys is always a {@see EcommerceProductVariant}; a
 * product without options simply has one variant with no option values.
 */
class EcommerceProduct extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_HIDDEN = 'hidden';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_ACTIVE, self::STATUS_HIDDEN];

    protected $table = 'ecommerce_products';

    protected $fillable = [
        'ecommerce_store_id',
        'ecommerce_category_id',
        'ecommerce_brand_id',
        'name',
        'description',
        'image',
        'status',
        'has_variants',
        'weight_grams',
        'length_cm',
        'width_cm',
        'height_cm',
        'is_returnable',
        'sort_order',
        'rating_avg',
        'rating_count',
    ];

    protected $casts = [
        'has_variants' => 'boolean',
        'is_returnable' => 'boolean',
        'weight_grams' => 'integer',
        'length_cm' => 'float',
        'width_cm' => 'float',
        'height_cm' => 'float',
    ];

    protected $appends = ['image_url'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(EcommerceCategory::class, 'ecommerce_category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(EcommerceBrand::class, 'ecommerce_brand_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(EcommerceStore::class, 'ecommerce_store_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(EcommerceProductVariant::class, 'ecommerce_product_id')->orderBy('sort_order')->orderBy('id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(EcommerceProductOption::class, 'ecommerce_product_id')->orderBy('sort_order')->orderBy('id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(EcommerceProductImage::class, 'ecommerce_product_id')->orderBy('sort_order')->orderBy('id');
    }

    public function productAttributes(): HasMany
    {
        return $this->hasMany(EcommerceProductAttribute::class, 'ecommerce_product_id')->orderBy('sort_order');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/ecommerce/products/'.$this->image) : null;
    }

    /** Own flag if set, otherwise whatever the category allows. */
    public function effectiveIsReturnable(): bool
    {
        if ($this->is_returnable !== null) {
            return (bool) $this->is_returnable && ($this->category?->effectiveIsReturnable() ?? true);
        }

        return $this->category?->effectiveIsReturnable() ?? true;
    }

    public function scopeSellable($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }
}
