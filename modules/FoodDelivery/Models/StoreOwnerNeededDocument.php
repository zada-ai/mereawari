<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Food-Model-StoreOwnerNeededDocument
 *
 * Admin-defined document requirement template for store owners.
 */
class StoreOwnerNeededDocument extends Model
{
    protected $table = 'food_store_owner_needed_documents';

    protected $fillable = [
        'name',
        'doc_type',
        'image_type',
        'document_name_front',
        'document_name_back',
        'has_identify_number',
        'identify_number_locale_key',
        'has_expiry_date',
        'is_editable',
        'is_required',
        'active',
    ];

    protected $casts = [
        'has_identify_number' => 'boolean',
        'has_expiry_date' => 'boolean',
        'is_editable' => 'boolean',
        'is_required' => 'boolean',
        'active' => 'boolean',
    ];
}
