<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DriverBannerPromotion extends Model
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'driver_banner_promotions';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'user_id',
        'image',
        'banner_promotion_plan',
        'status',
        'bonus_amount',
        'admin_remarks',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'bonus_amount' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the user that owns the banner promotion.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the detail records for the banner promotion.
     */
    public function details(): HasMany
    {
        return $this->hasMany(DriverBannerPromotionDetail::class);
    }

    /**
     * Scope a query to only include pending promotions.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope a query to only include approved promotions.
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope a query to only include rejected promotions.
     */
    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    /**
     * Scope a query to only include active (non-expired) promotions.
     */
    public function scopeActive($query)
    {
        return $query->where('status', '!=', 'expired');
    }

    /**
     * Get the full image URL.
     */
    public function getImageUrlAttribute()
    {
        if ($this->image) {
            return asset('storage/' . $this->image);
        }
        return null;
    }

    public static function maxDaysForPlan(string $plan): int
    {
        return $plan === 'weekly' ? 7 : 30;
    }

    public static function findActivePendingForUser(int $userId, string $plan): ?object
    {
        $maxDays = self::maxDaysForPlan($plan);
        return \Illuminate\Support\Facades\DB::table('driver_banner_promotions')
            ->where('user_id', $userId)
            ->where('banner_promotion_plan', $plan)
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subDays($maxDays))
            ->orderBy('id', 'desc')
            ->first();
    }

    public static function isInSamePeriod($promotion, string $plan): bool
    {
        $createdAt = \Carbon\Carbon::parse($promotion->created_at);
        return $plan === 'weekly' ? $createdAt->isSameWeek(now()) : $createdAt->isSameMonth(now());
    }

    public static function reuseParentIdIfPossible(?object $existing, string $plan): ?int
    {
        if (!$existing || !self::isInSamePeriod($existing, $plan)) {
            return null;
        }
        $used = DriverBannerPromotionDetail::uniqueSubmissionDates($existing->id);
        return $used < self::maxDaysForPlan($plan) ? (int) $existing->id : null;
    }

    public static function createParent(int $userId, string $imagePath, string $plan, $bonusAmount): int
    {
        return \Illuminate\Support\Facades\DB::table('driver_banner_promotions')->insertGetId([
            'user_id' => $userId,
            'image' => $imagePath,
            'banner_promotion_plan' => $plan,
            'status' => 'pending',
            'bonus_amount' => $bonusAmount,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function latestPendingForUser(int $userId, string $plan): ?object
    {
        return \Illuminate\Support\Facades\DB::table('driver_banner_promotions')
            ->where('user_id', $userId)
            ->where('banner_promotion_plan', $plan)
            ->where('status', 'pending')
            ->orderBy('id', 'desc')
            ->first();
    }

    public static function driverPlanForUser(int $userId): ?object
    {
        return \Illuminate\Support\Facades\DB::table('drivers')->where('user_id', $userId)->first();
    }

    public static function historyForUser(int $userId)
    {
        $history = \Illuminate\Support\Facades\DB::table('driver_banner_promotions as dbp')
            ->where('dbp.user_id', $userId)
            ->select('dbp.id', 'dbp.banner_promotion_plan', 'dbp.status', 'dbp.bonus_amount', 'dbp.admin_remarks', 'dbp.created_at', 'dbp.updated_at')
            ->orderByDesc('dbp.id')
            ->get();

        foreach ($history as $promotion) {
            $promotion->daily_submissions = DriverBannerPromotionDetail::detailsWithUrl($promotion->id);
            $promotion->statistics        = DriverBannerPromotionDetail::computeStatistics(
                $promotion->daily_submissions,
                $promotion->banner_promotion_plan
            );
        }
        return $history;
    }
}
