<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-MenuItemVariantOption
 *
 * Priced option within a menu item variant group.
 */
class MenuItemVariantOption extends Model
{
    protected $table = 'food_menu_item_variant_options';

    protected $fillable = [
        'food_menu_item_variant_group_id',
        'name',
        'price',
        'is_default',
        'active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'float',
        'is_default' => 'boolean',
        'active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** Variant group this option belongs to. */
    public function group(): BelongsTo
    {
        return $this->belongsTo(MenuItemVariantGroup::class, 'food_menu_item_variant_group_id');
    }
}
