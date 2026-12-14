<?php

namespace Modules\Pharmacy\Models;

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
 * @group Pharmacy-Model-PharmacyStore
 *
 * Pharmacy store branch entity (catalog, orders, payouts).
 */
class PharmacyStore extends Model
{
    use SoftDeletes;

    protected $table = 'pharmacy_stores';

    protected $fillable = [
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
        'delivery_radius_km',
        'minimum_order_value',
        'delivery_fee_type',
        'delivery_fee_flat',
        'delivery_fee_per_km',
        'delivery_fee_base_distance',
        'convenience_fee',
        'preparation_time_mins',
        'accepts_scheduled_orders',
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
        'accepts_scheduled_orders' => 'boolean',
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
        static::creating(function (PharmacyStore $store) {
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

    /** Store-specific minimum order, falling back to the platform default when unset. */
    public function resolvedMinimumOrderValue(): float
    {
        if ($this->minimum_order_value !== null) {
            return max(0, (float) $this->minimum_order_value);
        }

        return (float) (get_settings('pharmacy_default_minimum_order_value') ?: 0);
    }

    /** Owning user account (soft-deleted included). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Store-owner profile linked via the same user_id. */
    public function storeOwner(): BelongsTo
    {
        return $this->belongsTo(PharmacyStoreOwner::class, 'user_id', 'user_id');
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
        return $this->hasMany(PharmacyStorePayoutInfo::class, 'pharmacy_store_id');
    }

    /** KYC / compliance documents for the store. */
    public function documents(): HasMany
    {
        return $this->hasMany(PharmacyStoreDocument::class, 'store_id');
    }

    /** Categories belonging to this store. */
    public function categories(): HasMany
    {
        return $this->hasMany(PharmacyCategory::class, 'pharmacy_store_id')->orderBy('sort_order');
    }

    /** Products belonging to this store. */
    public function products(): HasMany
    {
        return $this->hasMany(PharmacyProduct::class, 'pharmacy_store_id');
    }

    /** Store-level offers linked to promo codes. */
    public function offers(): HasMany
    {
        return $this->hasMany(PharmacyStoreOffer::class, 'pharmacy_store_id');
    }

    /** Currently active store offers. */
    public function activeOffers(): HasMany
    {
        return $this->offers()->active();
    }

    /** Global browse tags this store is categorized under. */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(PharmacyStoreTag::class, 'pharmacy_store_tag_pivot', 'pharmacy_store_id', 'pharmacy_store_tag_id');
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
        return $this->hasMany(PharmacyStoreTiming::class, 'pharmacy_store_id')->orderBy('day_of_week');
    }

    /** Orders placed at this store. */
    public function orders(): HasMany
    {
        return $this->hasMany(PharmacyOrder::class, 'pharmacy_store_id');
    }

    /** Public URL for the store logo. */
    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo ? asset('storage/uploads/pharmacy/stores/'.$this->logo) : null;
    }

    /** Public URL for the store banner. */
    public function getBannerUrlAttribute(): ?string
    {
        return $this->banner ? asset('storage/uploads/pharmacy/stores/'.$this->banner) : null;
    }

    /** Owner display name from the related user. */
    public function getOwnerNameAttribute(): ?string
    {
        return $this->user?->name;
    }
}
