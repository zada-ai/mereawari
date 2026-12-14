<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Ecommerce-Model-EcommerceStoreOwnerDocument
 *
 * Uploaded KYC/compliance document for a ecommerce store owner.
 */
class EcommerceStoreOwnerDocument extends Model
{
    use SoftDeletes;

    protected $table = 'ecommerce_store_owner_documents';

    protected $fillable = [
        'owner_id',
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

    /** Owner this document belongs to. */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(EcommerceStoreOwner::class, 'owner_id');
    }

    /** Required document type this upload satisfies. */
    public function neededDocument(): BelongsTo
    {
        return $this->belongsTo(EcommerceStoreOwnerNeededDocument::class, 'document_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        return asset('storage/uploads/ecommerce/documents/store-owners/'.$this->owner_id.'/'.$this->image);
    }

    public function getBackImageUrlAttribute(): ?string
    {
        if (! $this->back_image) {
            return null;
        }

        return asset('storage/uploads/ecommerce/documents/store-owners/'.$this->owner_id.'/'.$this->back_image);
    }
}
