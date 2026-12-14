<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Ecommerce-Model-EcommerceStoreDocument
 *
 * Uploaded KYC/compliance document for a ecommerce store branch.
 */
class EcommerceStoreDocument extends Model
{
    use SoftDeletes;

    protected $table = 'ecommerce_store_documents';

    protected $fillable = [
        'store_id',
        'document_id',
        'image',
        'back_image',
        'identify_number',
        'expiry_date',
        'comment',
        'document_status',
    ];

    protected $casts = [
        'expiry_date' => 'datetime',
        'document_status' => 'integer',
    ];

    protected $appends = [
        'image_url',
        'back_image_url',
    ];

    /** Store branch this document belongs to. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(EcommerceStore::class, 'store_id');
    }

    /** Required document type this upload satisfies. */
    public function neededDocument(): BelongsTo
    {
        return $this->belongsTo(EcommerceStoreNeededDocument::class, 'document_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        return asset('storage/uploads/ecommerce/documents/stores/'.$this->store_id.'/'.$this->image);
    }

    public function getBackImageUrlAttribute(): ?string
    {
        if (! $this->back_image) {
            return null;
        }

        return asset('storage/uploads/ecommerce/documents/stores/'.$this->store_id.'/'.$this->back_image);
    }
}
