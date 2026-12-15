<?php

namespace Modules\Pharmacy\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;

/**
 * @group Pharmacy-Model-PharmacyCancellationReason
 *
 * Selectable cancellation reason code for customer, store, driver, or admin.
 */
class PharmacyCancellationReason extends Model
{
    use UuidModel;

    protected $table = 'pharmacy_cancellation_reasons';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'code',
        'actor',
        'label',
        'analytics_tag',
        'requires_note',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'requires_note' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
