<?php

namespace Modules\Ecommerce\Models;

use App\Models\Admin\ServiceLocation;
use App\Models\Admin\Zone;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\FoodDelivery\Models\FoodStorePayoutMethod;

/**
 * @group Ecommerce-Model-EcommerceStore
 *
 * Marketplace seller (one row per pickup location / "branch"): catalog, sub-orders, payouts.
 */
class EcommerceStore extends Model
{
    use SoftDeletes;

    protected $table = 'ecommerce_stores';

    protected $fillable = [
        'payout_withheld_at',
        'payout_withheld_reason',
        'user_id',
        'service_location_id',
        'zone_id',
        'name',
        'branch_code',
        'slug',
        'description',
        'logo',
        'banner',
        'address',
        'city',
        'postal_code',
        'latitude',
        'longitude',
        'handling_fee',
        'free_shipping_threshold',
        'minimum_order_value',
        'preparation_time_mins',
        'auto_accept_orders',
        'admin_commission',
        'commission_type',
        'approve',
        'active',
        'is_open',
        'status',
        'rating',
        'rating_count',
        'payout_account_name',
        'payout_account_number',
        'payout_ifsc_code',
        'payout_upi_id',
        'food_store_payout_method_id',
    ];

    protected $casts = [
        'payout_withheld_at' => 'datetime',
        'handling_fee' => 'float',
        'free_shipping_threshold' => 'float',
        'minimum_order_value' => 'float',
        'auto_accept_orders' => 'boolean',
        'approve' => 'boolean',
        'active' => 'boolean',
        'is_open' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    protected $appends = [
        'logo_url',
        'banner_url',
        'owner_name',
        'tag_names',
    ];

    protected static function booted(): void
    {
        static::creating(function (EcommerceStore $store) {
            if (empty($store->slug)) {
                $store->slug = static::uniqueSlug($store->name);
            }
        });
    }

    /** Build a unique slug for the store name, optionally excluding an existing id. */
    public static function uniqueSlug(string $name, ?int $exceptId = null): string
    {
        $base = Str::slug($name) ?: 'store';
        $slug = $base;
        $counter = 1;

        while (static::withTrashed()
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    /** Owning user account (soft-deleted included). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Store-owner profile linked via the same user_id. */
    public function storeOwner(): BelongsTo
    {
        return $this->belongsTo(EcommerceStoreOwner::class, 'user_id', 'user_id');
    }

    /** Service location this store operates under. */
    public function serviceLocation(): BelongsTo
    {
        return $this->belongsTo(ServiceLocation::class, 'service_location_id');
    }

    /** Delivery zone assigned to this store. */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'zone_id');
    }

    /** Preferred payout method for settlements (shared method/field definitions with Food). */
    public function payoutMethod(): BelongsTo
    {
        return $this->belongsTo(FoodStorePayoutMethod::class, 'food_store_payout_method_id');
    }

    /** Payout info records for this store. */
    public function payoutInfos(): HasMany
    {
        return $this->hasMany(EcommerceStorePayoutInfo::class, 'ecommerce_store_id');
    }

    /** KYC / compliance documents for the store. */
    public function documents(): HasMany
    {
        return $this->hasMany(EcommerceStoreDocument::class, 'store_id');
    }

    /** Products belonging to this store. */
    public function products(): HasMany
    {
        return $this->hasMany(EcommerceProduct::class, 'ecommerce_store_id');
    }

    /** Global browse tags this store is categorized under. */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(EcommerceStoreTag::class, 'ecommerce_store_tag_pivot', 'ecommerce_store_id', 'ecommerce_store_tag_id');
    }

    /** Comma-separated tag names when tags are eager-loaded. */
    public function getTagNamesAttribute(): string
    {
        if ($this->relationLoaded('tags')) {
            return $this->tags->pluck('name')->join(', ');
        }

        return '';
    }

    /** Weekly open/close timings. */
    public function timings(): HasMany
    {
        return $this->hasMany(EcommerceStoreTiming::class, 'ecommerce_store_id')->orderBy('day_of_week');
    }

    /** Public URL for the store logo. */
    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo ? asset('storage/uploads/ecommerce/stores/'.$this->logo) : null;
    }

    /** Public URL for the store banner. */
    public function getBannerUrlAttribute(): ?string
    {
        return $this->banner ? asset('storage/uploads/ecommerce/stores/'.$this->banner) : null;
    }

    /** Owner display name from the related user. */
    public function getOwnerNameAttribute(): ?string
    {
        return $this->user?->name;
    }
}
