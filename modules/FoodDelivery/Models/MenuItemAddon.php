<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-MenuItemAddon
 *
 * Optional priced addon that can be attached to a menu item.
 */
class MenuItemAddon extends Model
{
    protected $table = 'food_menu_item_addons';

    protected $fillable = [
        'food_menu_item_id',
        'name',
        'price',
        'food_type',
        'max_quantity',
        'sort_order',
        'active',
    ];

    protected $casts = [
        'price' => 'float',
        'max_quantity' => 'integer',
        'sort_order' => 'integer',
        'active' => 'boolean',
    ];

    /** Menu item this addon belongs to. */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'food_menu_item_id');
    }
}
