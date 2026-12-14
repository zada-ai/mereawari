<?php

namespace Modules\Courier\Models;

use App\Models\Admin\Driver;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Courier-Model-CourierOrderRating
 *
 * The customer's rating of the driver for one job (or a skip).
 */
class CourierOrderRating extends Model
{
    protected $table = 'courier_order_ratings';

    protected $fillable = ['courier_order_id', 'user_id', 'driver_id', 'rating', 'comment', 'tags', 'skipped'];

    protected $casts = ['tags' => 'array', 'skipped' => 'boolean', 'rating' => 'integer'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(CourierOrder::class, 'courier_order_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
