<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

class LandingModuleTranslation extends Model
{
    protected $table = 'landing_module_translations';

    protected $fillable = ['landing_module_id', 'locale', 'name', 'tagline', 'steps', 'cta_label'];

    protected $casts = ['steps' => 'array'];
}
