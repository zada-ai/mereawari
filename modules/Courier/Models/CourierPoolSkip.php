<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Courier-Model-CourierPoolSkip
 *
 * A driver hiding a pool job from their own list.
 */
class CourierPoolSkip extends Model
{
    protected $table = 'courier_pool_skips';

    public $timestamps = false;

    protected $fillable = ['courier_order_id', 'driver_id', 'created_at'];
}
