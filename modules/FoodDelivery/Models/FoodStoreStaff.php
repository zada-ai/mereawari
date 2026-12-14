<?php

namespace Modules\FoodDelivery\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\FoodDelivery\Enums\FoodStoreStaffRole;

/**
 * @group Food-Model-FoodStoreStaff
 *
 * Staff member invited by a store owner with role and branch access.
 */
class FoodStoreStaff extends Model
{
    use SoftDeletes;

    protected $table = 'food_store_staff';

    protected $fillable = [
        'user_id',
        'food_store_owner_id',
        'role',
        'display_name',
        'phone',
        'active',
        'invited_by_user_id',
        'last_login_at',
    ];

    protected $casts = [
        'active' => 'boolean',
        'last_login_at' => 'datetime',
        'role' => FoodStoreStaffRole::class,
    ];

    protected $appends = [
        'role_label',
        'email',
        'name',
    ];

    /** Linked user account (soft-deleted included). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Store owner this staff member belongs to. */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(FoodStoreOwner::class, 'food_store_owner_id');
    }

    /** User who sent the staff invite. */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }

    /** Store branches this staff member can access. */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(
            FoodStore::class,
            'food_store_staff_branches',
            'food_store_staff_id',
            'food_store_id',
        )->withTimestamps();
    }

    /** Human-readable label for the staff role enum. */
    public function getRoleLabelAttribute(): string
    {
        return $this->role?->label() ?? '';
    }

    /** Staff email from the related user. */
    public function getEmailAttribute(): ?string
    {
        return $this->user?->email;
    }

    /** Display name, falling back to the linked user name. */
    public function getNameAttribute(): ?string
    {
        return $this->display_name ?: $this->user?->name;
    }
}
