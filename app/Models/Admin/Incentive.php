<?php

namespace App\Models\Admin;

use Carbon\Carbon;
use App\Models\Traits\HasActive;
use App\Base\Services\OTP\CanSendOTP;
use App\Models\Traits\DeleteOldFiles;
use Illuminate\Notifications\Notifiable;
use App\Models\Traits\UserAccessScopeTrait;
use Illuminate\Database\Eloquent\Model;
use App\Base\Uuid\UuidModel;


class Incentive extends Model 
{
    use CanSendOTP,
    DeleteOldFiles,
    HasActive,
    Notifiable,
    UserAccessScopeTrait,
    UuidModel;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'incentives';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'ride_count', 'amount','mode','zone_type_id',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        
    ];

    /**
     * The attributes that have files that should be auto deleted on updating or deleting.
     *
     * @var array
     */
    public $deletableFiles = [
    ];

    /**
     * The attributes that can be used for sorting with query string filtering.
     *
     * @var array
     */
    public $sortable = [
        
    ];

    /**
     * The relationships that can be loaded with query string filtering includes.
     *
     * @var array
     */
    public $includes = [
    ];

    /**
    * The accessors to append to the model's array form.
    *
    * @var array
    */
    protected $appends = [

    ];

    public function zoneTypeDetail()
    {
        return $this->belongsTo(ZoneType::class, 'zone_type_id', 'id');
    }

    public static function activeUserPlanForMode(int $userId, string $mode): ?object
    {
        return \Illuminate\Support\Facades\DB::table('user_incentive_plans')
            ->join('incentives', function ($join) {
                $join->on(
                    \Illuminate\Support\Facades\DB::raw('user_incentive_plans.incentive_id COLLATE utf8mb4_unicode_ci'),
                    '=',
                    \Illuminate\Support\Facades\DB::raw('incentives.id COLLATE utf8mb4_unicode_ci')
                );
            })
            ->where('user_incentive_plans.user_id', $userId)
            ->where('user_incentive_plans.status', 'active')
            ->where('incentives.mode', $mode)
            ->select('user_incentive_plans.*')
            ->first();
    }

    public static function latestCancelledUserPlan(int $userId, $incentiveId): ?object
    {
        return \Illuminate\Support\Facades\DB::table('user_incentive_plans')
            ->where('user_id', $userId)
            ->where('incentive_id', $incentiveId)
            ->where('status', 'cancelled')
            ->orderByDesc('updated_at')
            ->first();
    }

    public static function transitionUserPlan(int $activeId, string $status): void
    {
        \Illuminate\Support\Facades\DB::table('user_incentive_plans')
            ->where('id', $activeId)
            ->update(['status' => $status, 'updated_at' => now()]);
    }

    public static function planEndDateFor(string $mode)
    {
        return $mode === 'daily' ? now()->endOfDay() : now()->endOfWeek();
    }

    public static function createUserPlan(int $userId, $incentiveId, string $mode): ?object
    {
        $newId = \Illuminate\Support\Facades\DB::table('user_incentive_plans')->insertGetId([
            'user_id'      => $userId,
            'incentive_id' => $incentiveId,
            'status'       => 'active',
            'start_date'   => now(),
            'end_date'     => self::planEndDateFor($mode),
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
        return \Illuminate\Support\Facades\DB::table('user_incentive_plans')->where('id', $newId)->first();
    }
}
