<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

class LandingPageTranslation extends Model
{
    protected $table = 'landing_page_translations';

    protected $fillable = ['landing_page_id', 'locale', 'title', 'body'];
}
