<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Courier-Model-CourierParcelCategoryTranslation
 */
class CourierParcelCategoryTranslation extends Model
{
    protected $table = 'courier_parcel_category_translations';

    public $timestamps = false;

    protected $fillable = ['category_id', 'locale', 'name', 'description'];
}
