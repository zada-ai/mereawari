<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

class EcommerceDeliveryRating extends Model
{
    protected $table = 'ecommerce_delivery_ratings';

    protected $guarded = [];

    protected $casts = ['rating' => 'integer', 'tags' => 'array'];
}
