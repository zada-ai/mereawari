<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Ecommerce-Model-EcommerceReviewReply
 */
class EcommerceReviewReply extends Model
{
    protected $table = 'ecommerce_review_replies';

    protected $fillable = ['ecommerce_review_id', 'ecommerce_store_id', 'body', 'edited_at'];

    protected $casts = ['edited_at' => 'datetime'];
}
