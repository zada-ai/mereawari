<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Food-Model-MenuCategory
 *
 * Store menu section that groups menu items.
 */
class MenuCategory extends Model
{
    use SoftDeletes;

    protected $table = 'food_menu_categories';

    protected $fillable = [
        'food_store_id',
        'name',
        'sort_order',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** Store this category belongs to. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(FoodStore::class, 'food_store_id');
    }

    /** Menu items under this category. */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'food_menu_category_id')->orderBy('sort_order');
    }

}
