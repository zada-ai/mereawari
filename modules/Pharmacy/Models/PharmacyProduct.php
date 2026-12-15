<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Pharmacy-Model-PharmacyProduct
 *
 * A single pharmacy SKU — unlike Food's MenuItem, this is a flat, unit/weight-based
 * catalog entry with its own stock count rather than a customizable dish.
 */
class PharmacyProduct extends Model
{
    use SoftDeletes;

    protected $table = 'pharmacy_products';

    protected $fillable = [
        'pharmacy_category_id',
        'pharmacy_store_id',
        'sku',
        'name',
        'generic_name',
        'manufacturer',
        'strength',
        'dosage_form',
        'pack_size',
        'description',
        'image',
        'unit_of_measure',
        'unit_value',
        'price',
        'discount_price',
        'stock_qty',
        'requires_prescription',
        'is_returnable',
        'is_available',
        'active',
        'sort_order',
    ];

    protected $casts = [
        'unit_value' => 'float',
        'price' => 'float',
        'discount_price' => 'float',
        'stock_qty' => 'integer',
        'requires_prescription' => 'boolean',
        'is_returnable' => 'boolean',
        'is_available' => 'boolean',
        'active' => 'boolean',
    ];

    protected $appends = ['image_url', 'effective_price', 'in_stock'];

    public const UNITS = ['kg', 'g', 'l', 'ml', 'pcs', 'pack', 'strip', 'tablet', 'capsule', 'bottle', 'tube', 'vial'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(PharmacyCategory::class, 'pharmacy_category_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(PharmacyStore::class, 'pharmacy_store_id');
    }

    public function productAttributes(): HasMany
    {
        return $this->hasMany(PharmacyProductAttribute::class, 'pharmacy_product_id')->orderBy('sort_order');
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(PharmacyCartItem::class, 'pharmacy_product_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(PharmacyOrderItem::class, 'pharmacy_product_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/pharmacy/products/'.$this->image) : null;
    }

    public function getEffectivePriceAttribute(): float
    {
        return (float) ($this->discount_price ?? $this->price);
    }

    public function getInStockAttribute(): bool
    {
        return $this->is_available && $this->stock_qty > 0;
    }
}
