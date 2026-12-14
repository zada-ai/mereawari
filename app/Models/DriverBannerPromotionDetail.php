<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverBannerPromotionDetail extends Model
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'driver_banner_promotions_detail';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'driver_banner_promotion_id',
        'image',
        'status',
        'admin_remarks',
        'submission_date',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'submission_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the parent banner promotion.
     */
    public function bannerPromotion(): BelongsTo
    {
        return $this->belongsTo(DriverBannerPromotion::class, 'driver_banner_promotion_id');
    }

    /**
     * Scope a query to only include pending submissions.
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope a query to only include approved submissions.
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope a query to only include rejected submissions.
     */
    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    /**
     * Get the full image URL.
     */
    public function getImageUrlAttribute()
    {
        if ($this->image) {
            return asset($this->image);
        }
        return null;
    }

    public static function uniqueSubmissionDates(int $promotionId): int
    {
        return \Illuminate\Support\Facades\DB::table('driver_banner_promotions_detail')
            ->where('driver_banner_promotion_id', $promotionId)
            ->distinct('submission_date')
            ->count('submission_date');
    }

    public static function totalSubmissions(int $promotionId): int
    {
        return \Illuminate\Support\Facades\DB::table('driver_banner_promotions_detail')
            ->where('driver_banner_promotion_id', $promotionId)
            ->count();
    }

    public static function findByDate(int $promotionId, string $date): ?object
    {
        return \Illuminate\Support\Facades\DB::table('driver_banner_promotions_detail')
            ->where('driver_banner_promotion_id', $promotionId)
            ->where('submission_date', $date)
            ->first();
    }

    public static function replaceForDay(object $existing, string $imagePath): void
    {
        if ($existing->image && \Illuminate\Support\Facades\Storage::disk('public')->exists($existing->image)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($existing->image);
        }
        \Illuminate\Support\Facades\DB::table('driver_banner_promotions_detail')
            ->where('id', $existing->id)
            ->update([
                'image' => $imagePath,
                'status' => 'pending',
                'admin_remarks' => null,
                'updated_at' => now(),
            ]);
    }

    public static function insertForDay(int $promotionId, string $imagePath, string $date): void
    {
        \Illuminate\Support\Facades\DB::table('driver_banner_promotions_detail')->insert([
            'driver_banner_promotion_id' => $promotionId,
            'image' => $imagePath,
            'status' => 'pending',
            'submission_date' => $date,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function approvedCountFor(int $promotionId): int
    {
        return \Illuminate\Support\Facades\DB::table('driver_banner_promotions_detail')
            ->where('driver_banner_promotion_id', $promotionId)
            ->where('status', 'approved')
            ->count();
    }

    public static function latestApprovedFor(int $promotionId): ?object
    {
        return \Illuminate\Support\Facades\DB::table('driver_banner_promotions_detail')
            ->where('driver_banner_promotion_id', $promotionId)
            ->where('status', 'approved')
            ->orderBy('submission_date', 'desc')
            ->first();
    }

    public static function latestFor(int $promotionId): ?object
    {
        return \Illuminate\Support\Facades\DB::table('driver_banner_promotions_detail')
            ->where('driver_banner_promotion_id', $promotionId)
            ->orderBy('submission_date', 'desc')
            ->first();
    }

    public static function resolveDisplayBanner(int $promotionId): ?object
    {
        return self::latestApprovedFor($promotionId) ?: self::latestFor($promotionId);
    }

    public static function detailsWithUrl(int $promotionId)
    {
        return \Illuminate\Support\Facades\DB::table('driver_banner_promotions_detail')
            ->where('driver_banner_promotion_id', $promotionId)
            ->select(
                'id', 'image',
                \Illuminate\Support\Facades\DB::raw("CONCAT('storage/', image) as image_url"),
                'status', 'admin_remarks', 'submission_date', 'created_at'
            )
            ->orderBy('submission_date', 'asc')
            ->get();
    }

    public static function computeStatistics($details, ?string $plan): array
    {
        $collection = collect($details);
        $maxDays = DriverBannerPromotion::maxDaysForPlan((string) $plan);
        $approved = $collection->where('status', 'approved')->count();
        return [
            'total_submissions'   => $collection->count(),
            'approved_count'      => $approved,
            'pending_count'       => $collection->where('status', 'pending')->count(),
            'rejected_count'      => $collection->where('status', 'rejected')->count(),
            'required_days'       => $maxDays,
            'progress_percentage' => $maxDays > 0 ? ($approved / $maxDays) * 100 : 0,
        ];
    }
}
