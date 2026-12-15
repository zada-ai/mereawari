<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Food-Model-MenuItemVariantGroup
 *
 * Named choice group (e.g. size) for a menu item's variants.
 */
class MenuItemVariantGroup extends Model
{
    protected $table = 'food_menu_item_variant_groups';

    protected $fillable = [
        'food_menu_item_id',
        'name',
        'is_required',
        'sort_order',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** Menu item this variant group belongs to. */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'food_menu_item_id');
    }

    /** Selectable options within this variant group. */
    public function options(): HasMany
    {
        return $this->hasMany(MenuItemVariantOption::class, 'food_menu_item_variant_group_id')
            ->orderBy('sort_order');
    }
}
