<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

class LandingSectionTranslation extends Model
{
    protected $table = 'landing_section_translations';

    protected $fillable = ['landing_section_id', 'locale', 'title', 'subtitle', 'extra'];

    protected $casts = ['extra' => 'array'];
}
