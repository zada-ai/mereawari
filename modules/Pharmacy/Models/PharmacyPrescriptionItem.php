<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyPrescriptionItem
 *
 * One product line on a prescription — lets a pharmacist partially approve a prescription
 * (approve some line items, reject others) via quantity_approved.
 */
class PharmacyPrescriptionItem extends Model
{
    protected $table = 'pharmacy_prescription_items';

    protected $fillable = [
        'pharmacy_prescription_id',
        'pharmacy_product_id',
        'quantity_requested',
        'quantity_approved',
    ];

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(PharmacyPrescription::class, 'pharmacy_prescription_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(PharmacyProduct::class, 'pharmacy_product_id');
    }

    /** Null = not yet reviewed. */
    public function isResolved(): bool
    {
        return ! is_null($this->quantity_approved);
    }
}
