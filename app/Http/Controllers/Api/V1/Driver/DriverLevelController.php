<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Admin\Driver;
use App\Base\Constants\Auth\Role;
use App\Base\Libraries\QueryFilter\QueryFilterContract;
use App\Models\Request\Request as RequestRequest;
use App\Models\Payment\DriverWallet;
use App\Base\Constants\Masters\WalletRemarks;
use Kreait\Firebase\Contract\Database;
use App\Models\Admin\DriverLevelDetail;
use App\Models\Admin\DriverLevelUp;
use App\Transformers\Driver\LevelTransformer;
use App\Transformers\Payment\RewardHistoryTransformer;
use Illuminate\Support\Facades\Log;
use App\Models\Admin\ZoneType;
use Carbon\Carbon;
use App\Models\Admin\Incentive;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
/**
 * @group Loyalty And Reward History
 * @authenticated
 *
 * APIs for Listing Loyalty and Reward history
 */
class DriverLevelController extends Controller
{
    protected $request;

    protected $database;


    public function __construct(Request $request,Database $database)
    {
        $this->request = $request;
        $this->database = $database;
        
    }

    /**
     * List Driver levels and targets for the next level
     *
     * **Authorization**: Requires a Bearer token in the Authorization header.
     *
     * **Header Example**:
     * ```
     * Authorization: Bearer <your_token_here>
     * ```
     * 
     * @authenticated
     * 
     * @group Loyalty And Reward History
     * @return \Illuminate\Http\JsonResponse
     * 
     * @response 
     * {
     *      "success": true,
     *      "message": "levels-listed",
     *      "data": [
     *          {
     *              "id": "0300b763-673a-420b-b740-04e0e8ed1624",
     *              "level": 1,
     *              "min_ride_count": 2,
     *              "min_ride_amount": 10,
     *              "is_min_ride": 1,
     *              "is_min_earning": 1,
     *              "level_icon": "http://localhost/new_vue_tagxi/public/storage/uploads/driver/levels/1KFhqrwdf6NByKYUHbVHBKMF5WSJSEheIp2v6Qn5.jpg",
     *              "created_at": "2024-10-28 04:41 PM",
     *              "levelDetails": {
     *                  "data": {
     *                      "id": "38dfeae2-a0ef-4081-b28c-e81cb953ae0a",
     *                      "level": 1,
     *                      "level_id": "0300b763-673a-420b-b740-04e0e8ed1624",
     *                      "is_min_ride_completed": 1,
     *                      "is_min_earning_completed": 1,
     *                      "level_icon": "http://localhost/new_vue_tagxi/public/storage/uploads/driver/levels/1KFhqrwdf6NByKYUHbVHBKMF5WSJSEheIp2v6Qn5.jpg",
     *                      "created_at": "2024-11-14 02:28 PM"
     *                  }
     *              }
     *          }
     *      ],
     *      "meta": {
     *          "pagination": {
     *              "total": 1,
     *              "count": 1,
     *              "per_page": 15,
     *              "current_page": 1,
     *              "total_pages": 1,
     *              "links": {}
     *          }
     *      }
     *  }
    */
    public function listLevel() {
        $levels = [];
        $driver = auth()->user()->driver;
        $type = $driver->driverVehicleTypeDetail()->where('signed_vehicle',true)->first();

        $lastRide = $driver->requestDetail()->orderBy('created_at','DESC')->whereHas('zoneType', function($typeQuery) use ($type) {
            $typeQuery->where('type_id',$type->vehicle_type);
        })->first();

        if ($lastRide) 
        {

            $zoneType = $lastRide->zoneType()->where('type_id',$type->vehicle_type)->first();

            if(!$zoneType){
                $levels = [];
            }else{
                $levels = DriverLevelUp::where('zone_type_id',$zoneType->id)->orderBy('level')->get();
            }

        }
        $result = fractal($levels, new LevelTransformer);
        return $this->respondSuccess($result, 'levels-listed');
    }
    /**
     * List User reward History
     *
     * Retrieve the reward history of a user or driver based on their role.
     *
     * **Authorization**: Requires a Bearer token in the Authorization header.
     *
     * **Header Example**:
     * ```
     * Authorization: Bearer <your_token_here>
     * ```
     * 
     * @authenticated
     * 
     * @group Loyalty And Reward History
     * @return \Illuminate\Http\JsonResponse

     * @response 
     * {
     *      "success": true,
     *      "message": "rewards-listed",
     *      "data": [
     *          {
     *              "id": "8f89240a-98e5-410c-80c8-8ddbb912ba03",
     *              "request_id": null,
     *              "is_credit": true,
     *              "amount": 0,
     *              "reward_points": 15,
     *              "remarks": "Driver Level Up Bonus Reward",
     *              "created_at": "14th Nov 02:28 PM"
     *          },
     *      ],
     *      "meta": {
     *          "pagination": {
     *              "total": 9,
     *              "count": 9,
     *              "per_page": 15,
     *              "current_page": 1,
     *              "total_pages": 1,
     *              "links": {}
     *          }
     *      }
     *  }
    */
    public function listRewards() {
        if (auth()->user()->hasRole(Role::USER)) {
            $history = auth()->user()->rewardHistory()->orderBy('created_at','desc')->paginate();
        } elseif (auth()->user()->hasRole(Role::DRIVER)) {
            $history = auth()->user()->driver->loyaltyHistory()->orderBy('created_at','desc')->paginate();
        }
        $result = fractal($history, new RewardHistoryTransformer);
        return $this->respondSuccess($result, 'rewards-listed');
    }

    public function getDriverPlans(Request $request)
    {
        $zone_type_id = ZoneType::where('zone_id', $request->zone_id)
            ->where('type_id', $request->vehicle_type)
            ->value('id');

        $plans = Incentive::whereIn('mode', ['daily', 'weekly'])
            ->where('zone_type_id', $zone_type_id)
            ->get()
            ->groupBy('mode');

        $user_plan_ids = DB::table('user_incentive_plans')
            ->where('user_id', auth()->user()->id)
            ->where('status', 'active')
            ->pluck('incentive_id')
            ->toArray();

        $formattedPlans = [];

        foreach ($plans as $mode => $planGroup) {
            $formattedPlans[$mode] = $planGroup->map(function ($plan) use ($user_plan_ids) {
                return [
                    'id' => $plan->id,
                    'plan_name' => $plan->plan_name,
                    'ride_count' => $plan->ride_count,
                    'amount' => $plan->amount,
                    'ride_acceptance_rate' => $plan->ride_acceptance_rate,
                    'online_hour_limit' => $plan->online_hour_limit,
                    'mode' => $plan->mode,
                    'zone_type_id' => $plan->zone_type_id,
                    'current_plan_is' => in_array($plan->id, $user_plan_ids),
                ];
            })->values();
        }

        return response()->json([
            'status' => true,
            'message' => 'Incentive plans fetched successfully',
            'data' => $formattedPlans,
        ], 200);
    }

    public function uploadBanner(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'image' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'errors' => $validator->errors()->first()], 422);
        }

        $userId = auth()->user()->id;
        $today = Carbon::today()->toDateString();

        $driver = \App\Models\Admin\VehicleType::resolveDriverBannerContext($userId);

        if (!$driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found.'], 404);
        }
        if (!$driver->banner_promotion_plan) {
            return response()->json(['status' => false, 'message' => 'Please select a banner promotion plan first.'], 400);
        }

        $plan = $driver->banner_promotion_plan;
        $maxDays = \App\Models\DriverBannerPromotion::maxDaysForPlan($plan);

        $existingPromotion = \App\Models\DriverBannerPromotion::findActivePendingForUser($userId, $plan);
        $promotionId = \App\Models\DriverBannerPromotion::reuseParentIdIfPossible($existingPromotion, $plan);
        $createNewParent = $promotionId === null;

        if ($createNewParent) {
            $path = store_banner_promo_image($request->file('image'));
            $promotionId = \App\Models\DriverBannerPromotion::createParent(
                $userId, $path, $plan, $driver->banner_promotion_amount
            );
        }

        $existingDetail = \App\Models\DriverBannerPromotionDetail::findByDate($promotionId, $today);

        if ($existingDetail) {
            $path = store_banner_promo_image($request->file('image'));
            \App\Models\DriverBannerPromotionDetail::replaceForDay($existingDetail, $path);
            $message = "Today's banner updated successfully. It will be reviewed by admin.";
        } else {
            if (!$createNewParent) {
                $path = store_banner_promo_image($request->file('image'));
            }
            \App\Models\DriverBannerPromotionDetail::insertForDay($promotionId, $path, $today);
            $submissionCount = \App\Models\DriverBannerPromotionDetail::totalSubmissions($promotionId);
            $message = $createNewParent
                ? "Banner uploaded successfully. New {$plan} plan started. ({$submissionCount}/{$maxDays} days)"
                : "Banner uploaded successfully for today. ({$submissionCount}/{$maxDays} days)";
        }

        return response()->json([
            'status' => true,
            'message' => $message,
        ]);
    }

    // API: Get Driver Banner Promotion History with Details
    public function bannerHistory(Request $request)
    {
        $history = \App\Models\DriverBannerPromotion::historyForUser(auth()->user()->id);

        return response()->json([
            'status' => true,
            'message' => 'Banner promotion history fetched successfully.',
            'data' => $history,
        ]);
    }

    // API: Get Current Active Banner for Display
    public function getCurrentBanner()
    {
        $userId = auth()->user()->id;
        $today = now()->toDateString();

        $driver = \App\Models\DriverBannerPromotion::driverPlanForUser($userId);

        if (!$driver || !$driver->banner_promotion_plan) {
            return response()->json([
                'status' => false,
                'message' => 'No active banner promotion plan.',
                'data' => null,
            ]);
        }

        $activePromotion = \App\Models\DriverBannerPromotion::latestPendingForUser($userId, $driver->banner_promotion_plan);

        if (!$activePromotion) {
            return response()->json([
                'status' => false,
                'message' => 'No active promotion found. Please upload your first banner.',
                'data' => null,
            ]);
        }

        $todaySubmission = \App\Models\DriverBannerPromotionDetail::findByDate($activePromotion->id, $today);
        $displayBanner   = \App\Models\DriverBannerPromotionDetail::resolveDisplayBanner($activePromotion->id);
        $maxDays         = \App\Models\DriverBannerPromotion::maxDaysForPlan($activePromotion->banner_promotion_plan);
        $submissionCount = \App\Models\DriverBannerPromotionDetail::totalSubmissions($activePromotion->id);
        $approvedCount   = \App\Models\DriverBannerPromotionDetail::approvedCountFor($activePromotion->id);

        return response()->json([
            'status' => true,
            'message' => 'Current banner fetched successfully.',
            'data' => [
                'promotion' => [
                    'id' => $activePromotion->id,
                    'plan' => $activePromotion->banner_promotion_plan,
                    'bonus_amount' => $activePromotion->bonus_amount,
                    'status' => $activePromotion->status,
                ],
                'display_banner' => $displayBanner ? [
                    'image_url' => asset('storage/' . $displayBanner->image),
                    'status' => $displayBanner->status,
                    'submission_date' => $displayBanner->submission_date,
                ] : null,
                'today_submission' => $todaySubmission ? [
                    'uploaded' => true,
                    'status' => $todaySubmission->status,
                    'admin_remarks' => $todaySubmission->admin_remarks,
                ] : [
                    'uploaded' => false,
                ],
                'progress' => [
                    'total_submissions' => $submissionCount,
                    'approved_submissions' => $approvedCount,
                    'required_days' => $maxDays,
                    'progress_percentage' => round(($approvedCount / $maxDays) * 100, 2),
                ],
            ],
        ]);
    }

    public function selectDriverPlan(Request $request)
    {
        $request->validate([
            'incentive_id' => 'required|exists:incentives,id',
        ]);

        $userId    = auth()->id();
        $incentive = DB::table('incentives')->where('id', $request->incentive_id)->first();

        if (!$incentive) {
            return response()->json(['status' => false, 'message' => 'Invalid incentive plan'], 404);
        }

        $activePlan = Incentive::activeUserPlanForMode($userId, $incentive->mode);

        if ($activePlan) {
            if ($activePlan->incentive_id == $incentive->id) {
                $previousPlan = Incentive::latestCancelledUserPlan($userId, $incentive->id);
                if ($previousPlan) {
                    Incentive::transitionUserPlan($activePlan->id, 'cancelled');
                    Incentive::transitionUserPlan($previousPlan->id, 'active');
                    return response()->json([
                        'status' => true,
                        'message' => "Reactivated previous {$incentive->mode} plan",
                        'data'    => $previousPlan,
                    ]);
                }
                return response()->json([
                    'status' => true,
                    'message' => "Plan already active",
                    'data'    => $activePlan,
                ]);
            }
            Incentive::transitionUserPlan($activePlan->id, 'cancelled');
        }

        $newPlan = Incentive::createUserPlan($userId, $incentive->id, $incentive->mode);

        return response()->json([
            'status' => true,
            'message' => ucfirst($incentive->mode) . " plan activated successfully",
            'data'    => $newPlan,
        ]);
    }

    public function index(Request $request){

        $limit = $request->input('limit', 10);
        $search = $request->input('search');
        $type = $request->input('user_type');
        $driverId = $request->input('driver_id');
        $userId = $request->input('user_id') ? $request->input('user_id') : auth()->user()->id;
        $query = DB::table('recharge_requests as rr')
            ->leftJoin('users as d', 'd.id', '=', 'rr.requested_by')
            ->leftJoin('drivers as dr', 'dr.user_id', '=', 'd.id')
            ->select(
                'rr.id',
                'rr.amount',
                'dr.id as driver_id',
                DB::raw("CONCAT('" . url('/') . "/', rr.payment_receipt) as payment_receipt"),
                'rr.status',
                'rr.additional_comment',
                'rr.created_at',
                'd.name as name',
                'rr.reason_for_approve_disapprove',
                'd.mobile as mobile'
            )
            ->orderBy('rr.id', 'desc');

        // Apply search filter
        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('d.name', 'like', "%$search%")
                    ->orWhere('d.mobile', 'like', "%$search%");
            });
        }

        // Apply driver filter if driver_id is provided
        if (!empty($driverId)) {
            $query->where('dr.id', $driverId);
        }
        if (!empty($userId)) {
            $query->where('rr.requested_by', $userId);
        }
        if (!empty($type)) {
            $query->where('rr.type', $type);
        }

        $results = $query->paginate($limit);

        return response()->json([
            'results' => $results->items(),
            'paginator' => [
                'total' => $results->total(),
                'per_page' => $results->perPage(),
                'current_page' => $results->currentPage(),
                'last_page' => $results->lastPage(),
            ]
        ]);
    }
}
