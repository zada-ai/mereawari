<?php

namespace Modules\Grocery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Grocery-Model-GroceryProduct
 *
 * A single grocery SKU — unlike Food's MenuItem, this is a flat, unit/weight-based
 * catalog entry with its own stock count rather than a customizable dish.
 */
class GroceryProduct extends Model
{
    use SoftDeletes;

    protected $table = 'grocery_products';

    protected $fillable = [
        'grocery_category_id',
        'grocery_store_id',
        'sku',
        'name',
        'description',
        'image',
        'unit_of_measure',
        'unit_value',
        'price',
        'discount_price',
        'stock_qty',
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
        'is_returnable' => 'boolean',
        'is_available' => 'boolean',
        'active' => 'boolean',
    ];

    protected $appends = ['image_url', 'effective_price', 'in_stock'];

    public const UNITS = ['kg', 'g', 'l', 'ml', 'pcs', 'pack'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(GroceryCategory::class, 'grocery_category_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(GroceryStore::class, 'grocery_store_id');
    }

    public function productAttributes(): HasMany
    {
        return $this->hasMany(GroceryProductAttribute::class, 'grocery_product_id')->orderBy('sort_order');
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(GroceryCartItem::class, 'grocery_product_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(GroceryOrderItem::class, 'grocery_product_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/grocery/products/'.$this->image) : null;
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
