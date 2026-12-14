<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

class LandingItemTranslation extends Model
{
    protected $table = 'landing_item_translations';

    protected $fillable = ['landing_item_id', 'locale', 'title', 'text', 'extra'];

    protected $casts = ['extra' => 'array'];
}
