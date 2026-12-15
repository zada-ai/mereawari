<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Courier-Model-CourierCancellationReasonTranslation
 */
class CourierCancellationReasonTranslation extends Model
{
    protected $table = 'courier_cancellation_reason_translations';

    public $timestamps = false;

    protected $fillable = ['reason_id', 'locale', 'label'];
}
