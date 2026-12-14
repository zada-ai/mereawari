<?php

namespace Modules\Grocery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Grocery-Model-GroceryStoreOwner
 *
 * Merchant/owner profile that owns one or more grocery store branches.
 */
class GroceryStoreOwner extends Model
{
    use SoftDeletes;

    protected $table = 'grocery_store_owners';

    protected $fillable = [
        'user_id',
        'company_name',
        'approve',
        'active',
        'status',
    ];

    protected $casts = [
        'approve' => 'boolean',
        'active' => 'boolean',
    ];

    protected $appends = [
        'branch_count',
        'owner_name',
        'email',
        'mobile',
    ];

    /** Linked user account (soft-deleted included). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Store branches owned by this merchant. */
    public function stores(): HasMany
    {
        return $this->hasMany(GroceryStore::class, 'user_id', 'user_id');
    }

    /** Staff members invited under this owner. */
    public function staff(): HasMany
    {
        return $this->hasMany(GroceryStoreStaff::class, 'grocery_store_owner_id');
    }

    /** Owner KYC / compliance documents. */
    public function documents(): HasMany
    {
        return $this->hasMany(GroceryStoreOwnerDocument::class, 'owner_id');
    }

    /** Count of store branches for this owner. */
    public function getBranchCountAttribute(): int
    {
        return $this->stores()->count();
    }

    /** Owner display name from the related user. */
    public function getOwnerNameAttribute(): ?string
    {
        return $this->user?->name;
    }

    /** Owner email from the related user. */
    public function getEmailAttribute(): ?string
    {
        return $this->user?->email;
    }

    /** Owner mobile from the related user. */
    public function getMobileAttribute(): ?string
    {
        return $this->user?->mobile;
    }
}
