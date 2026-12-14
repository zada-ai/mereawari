<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LandingSection extends Model
{
    protected $table = 'landing_sections';

    protected $fillable = ['key', 'is_active', 'sort_order', 'settings'];

    protected $casts = ['is_active' => 'boolean', 'settings' => 'array'];

    public function translations(): HasMany
    {
        return $this->hasMany(LandingSectionTranslation::class, 'landing_section_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LandingItem::class, 'landing_section_id')->orderBy('sort_order')->orderBy('id');
    }
}
