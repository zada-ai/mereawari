<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Food-Model-StoreDocument
 *
 * Uploaded KYC/compliance document for a food store branch.
 */
class StoreDocument extends Model
{
    use SoftDeletes;

    protected $table = 'food_store_documents';

    protected $fillable = [
        'food_store_id',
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
        return $this->belongsTo(FoodStore::class, 'food_store_id');
    }

    /** Required document type this upload satisfies. */
    public function neededDocument(): BelongsTo
    {
        return $this->belongsTo(StoreNeededDocument::class, 'document_id');
    }

    /** Public URL for the front document image. */
    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        return asset('storage/uploads/food/documents/stores/'.$this->food_store_id.'/'.$this->image);
    }

    /** Public URL for the back document image. */
    public function getBackImageUrlAttribute(): ?string
    {
        if (! $this->back_image) {
            return null;
        }

        return asset('storage/uploads/food/documents/stores/'.$this->food_store_id.'/'.$this->back_image);
    }
}
