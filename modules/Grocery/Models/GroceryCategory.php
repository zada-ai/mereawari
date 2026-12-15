<?php

namespace Modules\Grocery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Grocery-Model-GroceryCategory
 */
class GroceryCategory extends Model
{
    use SoftDeletes;

    protected $table = 'grocery_categories';

    protected $fillable = [
        'grocery_store_id',
        'name',
        'image',
        'sort_order',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    protected $appends = ['image_url'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(GroceryStore::class, 'grocery_store_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(GroceryProduct::class, 'grocery_category_id')->orderBy('sort_order');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/grocery/categories/'.$this->image) : null;
    }
}
