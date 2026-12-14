<?php

namespace Modules\FoodDelivery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Food-Model-StoreOwnerDocument
 *
 * Uploaded KYC/compliance document for a store owner account.
 */
class StoreOwnerDocument extends Model
{
    use SoftDeletes;

    protected $table = 'food_store_owner_documents';

    protected $fillable = [
        'user_id',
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

    /** Owner user account (soft-deleted included). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Required document type this upload satisfies. */
    public function neededDocument(): BelongsTo
    {
        return $this->belongsTo(StoreOwnerNeededDocument::class, 'document_id');
    }

    /** Public URL for the front document image. */
    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        return asset('storage/uploads/food/documents/store-owners/'.$this->user_id.'/'.$this->image);
    }

    /** Public URL for the back document image. */
    public function getBackImageUrlAttribute(): ?string
    {
        if (! $this->back_image) {
            return null;
        }

        return asset('storage/uploads/food/documents/store-owners/'.$this->user_id.'/'.$this->back_image);
    }
}
