<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LandingModule extends Model
{
    protected $table = 'landing_modules';

    protected $fillable = ['key', 'icon', 'image', 'screenshot', 'screenshot_is_mockup', 'cta_url', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'screenshot_is_mockup' => 'boolean'];

    public function translations(): HasMany
    {
        return $this->hasMany(LandingModuleTranslation::class, 'landing_module_id');
    }
}
