<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-CuisineTranslation
 *
 * Locale-specific name for a cuisine taxonomy entry.
 */
class CuisineTranslation extends Model
{
    protected $table = 'food_cuisine_translations';

    protected $fillable = [
        'food_cuisine_id',
        'name',
        'locale',
    ];

    /** Parent cuisine this translation belongs to. */
    public function cuisine(): BelongsTo
    {
        return $this->belongsTo(Cuisine::class, 'food_cuisine_id');
    }
}
