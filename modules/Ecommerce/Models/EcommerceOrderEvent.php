<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Ecommerce-Model-EcommerceOrderEvent
 *
 * Append-only timeline row.
 */
class EcommerceOrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ecommerce_order_events';

    protected $fillable = ['ecommerce_order_id', 'ecommerce_sub_order_id', 'type', 'actor', 'note', 'meta'];

    protected $casts = ['meta' => 'array'];
}
