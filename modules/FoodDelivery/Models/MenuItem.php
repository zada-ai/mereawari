<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Food-Model-MenuItem
 *
 * Sellable dish/product on a store menu, with optional variants and addons.
 */
class MenuItem extends Model
{
    use SoftDeletes;

    protected $table = 'food_menu_items';

    protected $fillable = [
        'food_menu_category_id',
        'food_store_id',
        'name',
        'description',
        'image',
        'base_price',
        'discount',
        'discount_type',
        'food_type',
        'is_available',
        'preparation_time_mins',
        'sort_order',
        'active',
        'has_variants',
    ];

    protected $casts = [
        'base_price' => 'float',
        'discount' => 'float',
        'is_available' => 'boolean',
        'active' => 'boolean',
        'has_variants' => 'boolean',
        'sort_order' => 'integer',
        'preparation_time_mins' => 'integer',
    ];

    protected $appends = [
        'image_url',
    ];

    /** Menu category this item belongs to. */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'food_menu_category_id');
    }

    /** Store this item belongs to. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(FoodStore::class, 'food_store_id');
    }

    /** Variant option groups (size, crust, etc.). */
    public function variantGroups(): HasMany
    {
        return $this->hasMany(MenuItemVariantGroup::class, 'food_menu_item_id')->orderBy('sort_order');
    }

    /** Optional addons that can be attached to this item. */
    public function addons(): HasMany
    {
        return $this->hasMany(MenuItemAddon::class, 'food_menu_item_id')->orderBy('sort_order');
    }

    /** Order line items that reference this menu item. */
    public function orderItems(): HasMany
    {
        return $this->hasMany(FoodOrderItem::class, 'food_menu_item_id');
    }

    /** Cart line items that reference this menu item. */
    public function cartItems(): HasMany
    {
        return $this->hasMany(FoodCartItem::class, 'food_menu_item_id');
    }

    /** Public URL for the menu item image. */
    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/food/menu-items/'.$this->image) : null;
    }
}
