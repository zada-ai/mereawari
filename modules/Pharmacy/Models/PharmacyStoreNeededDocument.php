<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @group Pharmacy-Model-PharmacyStoreNeededDocument
 *
 * Admin-defined document requirement template for store branches.
 */
class PharmacyStoreNeededDocument extends Model
{
    protected $table = 'pharmacy_store_needed_documents';

    protected $fillable = [
        'name',
        'doc_type',
        'document_name_front',
        'document_name_back',
        'has_identify_number',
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
