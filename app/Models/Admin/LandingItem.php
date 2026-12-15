<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LandingItem extends Model
{
    protected $table = 'landing_items';

    protected $fillable = ['landing_section_id', 'sort_order', 'is_active', 'icon', 'image', 'link', 'value'];

    protected $casts = ['is_active' => 'boolean'];

    public function translations(): HasMany
    {
        return $this->hasMany(LandingItemTranslation::class, 'landing_item_id');
    }
}
