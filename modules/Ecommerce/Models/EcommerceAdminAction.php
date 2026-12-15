<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Ecommerce-Model-EcommerceAdminAction
 */
class EcommerceAdminAction extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ecommerce_admin_actions';

    protected $fillable = ['admin_id', 'action', 'subject_type', 'subject_id', 'ecommerce_store_id', 'note', 'meta'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];
}
