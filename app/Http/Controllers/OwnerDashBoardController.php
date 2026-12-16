<?php

namespace App\Http\Controllers;
use Inertia\Inertia;
use App\Models\Request\Request;
use App\Models\Request\RequestBill;
use App\Models\Admin\Driver;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Session;
use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\Fleet;
use App\Models\Admin\Owner;
use App\Models\Admin\ServiceLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request as HttpRequest;
use App\Models\Admin\FranchiseEarning;

class OwnerDashBoardController extends BaseController
{
    public function index() 
    {
        // need to do the zpne
        
        if(auth()->user()->hasRole('owner'))
        {
            $owner = auth()->user()->owner;

            return $this->IndividualDashboard();

        }
        $firebaseSettings = [
            'firebase_api_key' => get_firebase_settings('firebase_api_key'),
            'firebase_auth_domain' => get_firebase_settings('firebase_auth_domain'),
            'firebase_database_url' => get_firebase_settings('firebase_database_url'),
            'firebase_project_id' => get_firebase_settings('firebase_project_id'),
            'firebase_storage_bucket' => get_firebase_settings('firebase_storage_bucket'),
            'firebase_messaging_sender_id' => get_firebase_settings('firebase_messaging_sender_id'),
            'firebase_app_id' => get_firebase_settings('firebase_app_id'),
        ];

        $driver_ids = Driver::where(function ($q) {
                $q->whereNotNull('owner_id')->orWhereNotNull('driver_owner_id');
            })->pluck('id');

        return Inertia::render('pages/owner-dashboard/index', [
            'driverIds' => $driver_ids,
            'firebaseSettings'=>$firebaseSettings,

        ]);
    }

    public function ownersData(HttpRequest $request) 
    {
        $service_location_id = $request->service_location_id;
        // card Datas 
        $total_owners = Owner::selectRaw('
                                        IFNULL(SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END),0) AS approved,
                                        IFNULL((SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS approve_percentage,
                                        IFNULL((SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS decline_percentage,
                                        IFNULL(SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END),0) AS declined,
                                        count(*) AS total
                                    ')
                                ->whereHas('user', function ($query) {
                                    $query->companyKey();
                                });

        $total_owners = $total_owners->whereIn('service_location_id',get_user_location_ids(auth()->user()));
        if($service_location_id && $service_location_id !== 'all'){
            $total_owners = $total_owners->where('service_location_id',$service_location_id);
        }

        $total_owners = $total_owners->first();

        $total_fleets = Fleet::selectRaw('
                                        IFNULL(SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END),0) AS approved,
                                        IFNULL((SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS approve_percentage,
                                        IFNULL((SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS decline_percentage,
                                        IFNULL(SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END),0) AS declined,
                                        count(*) AS total
                                    ')
                                ->whereHas('user', function ($query) {
                                    $query->companyKey();
                                });

        $total_fleets = $total_fleets->whereHas('user', function ($q) use ($service_location_id) {
            $q->whereIn('service_location_id',get_user_location_ids(auth()->user()));
        });                  
        if($service_location_id && $service_location_id !== 'all'){
            $total_fleets = $total_fleets->whereHas('user', function ($q) use ($service_location_id) {
                $q->where('service_location_id',$service_location_id);
            });
        }


        $total_fleets = $total_fleets->first();

        $total_drivers = Driver::selectRaw('
                        IFNULL(SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END),0) AS approved,
                        IFNULL((SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS approve_percentage,
                        IFNULL((SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS decline_percentage,
                        IFNULL(SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END),0) AS declined,
                        count(*) AS total
                    ')
                ->whereHas('user', function ($query) {
                    $query->companyKey();
                });
        $total_drivers = $total_drivers->whereIn('service_location_id',get_user_location_ids(auth()->user()));
        if($service_location_id && $service_location_id !== 'all'){
            $total_drivers = $total_drivers->where('service_location_id',$service_location_id);
        }

        $total_drivers = $total_drivers->whereNotNull('owner_id')->first();

         return  response()->json([
            'total_drivers' => $total_drivers,
            'total_fleets' => $total_fleets,
            'total_owners' => $total_owners,
        ],200);
    }

    public function ownerEarnings(HttpRequest $request){

        $service_location_id = $request->service_location_id;
        $today = date('Y-m-d');
        // card Datas
        $driver_ids = Driver::whereNotNull('owner_id')->pluck('id');

        //Today Earnings && today trips
        $cardEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=0,request_bills.total_amount,0)),0)";
        $cashEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=1,request_bills.total_amount,0)),0)";
        $walletEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=2,request_bills.total_amount,0)),0)";
        $adminCommissionQuery = "IFNULL(ROUND(SUM(request_bills.admin_commision_with_tax), 2), 0)";
        $driverCommissionQuery = "IFNULL(SUM(request_bills.driver_commision),0)";
        $totalEarningsQuery = "$cardEarningsQuery + $cashEarningsQuery + $walletEarningsQuery";

        $todayEarnings = Request::leftJoin('request_bills', 'requests.id', '=', 'request_bills.request_id')
                        ->selectRaw("
                            {$cardEarningsQuery} AS card,
                            {$cashEarningsQuery} AS cash,
                            {$walletEarningsQuery} AS wallet,
                            {$totalEarningsQuery} AS total,
                            {$adminCommissionQuery} AS admin_commision,
                            {$driverCommissionQuery} AS driver_commision
                        ")
                        ->companyKey()
                        ->whereNotNull('requests.owner_id')
                        ->where('requests.is_completed', true);

        $todayEarnings = $todayEarnings->whereIn('service_location_id',get_user_location_ids(auth()->user()));
       if($service_location_id && $service_location_id !== 'all'){
            $todayEarnings = $todayEarnings->where('service_location_id',$service_location_id);
        }
        $todayEarnings = $todayEarnings->whereDate('requests.trip_start_time',date('Y-m-d'))
                                    ->first();
    

        $todayTrips = Request::companyKey()
                                    ->whereDate('created_at', $today)
                                    ->whereNotNull('owner_id')
                                    ->selectRaw('
                                        IFNULL(SUM(CASE WHEN is_completed=1 THEN 1 ELSE 0 END), 0) AS today_completed,
                                        IFNULL(SUM(CASE WHEN is_completed=0 AND is_cancelled=0 THEN 1 ELSE 0 END), 0) AS today_scheduled,
                                        IFNULL(SUM(CASE WHEN is_cancelled=1 THEN 1 ELSE 0 END), 0) AS today_cancelled
                                    ');
        $todayTrips = $todayTrips->whereIn('service_location_id',get_user_location_ids(auth()->user()));                            
        if($service_location_id && $service_location_id !== 'all'){
            $todayTrips = $todayTrips->where('service_location_id',$service_location_id);
        }
        $todayTrips = $todayTrips->whereDate('created_at', $today)->first();


        //Over All Earnings
        $overallEarnings = Request::leftJoin('request_bills','requests.id','request_bills.request_id')
                            ->selectRaw("
                            {$cardEarningsQuery} AS card,
                            {$cashEarningsQuery} AS cash,
                            {$walletEarningsQuery} AS wallet,
                            {$totalEarningsQuery} AS total,
                            {$adminCommissionQuery} as admin_commision,
                            {$driverCommissionQuery} as driver_commision")
                            ->companyKey()
                            ->whereNotNull('requests.owner_id')
                            ->where('requests.is_completed',true);

        $overallEarnings = $overallEarnings->whereIn('service_location_id',get_user_location_ids(auth()->user()));                            
        if($service_location_id && $service_location_id !== 'all'){
            $overallEarnings = $overallEarnings->where('service_location_id',$service_location_id);
        }
        $overallEarnings = $overallEarnings->first(); 


                            $startDate = Carbon::now()->startOfYear(); // Start of the current year (January 1st)
                            $endDate = Carbon::now();
                            $earningsData=[];

            $months = [];
            $a = [];
            $u = [];
            $d = [];                          
            while ($startDate->lte($endDate))
            {
                $from = Carbon::parse($startDate)->startOfMonth();
                $to = Carbon::parse($startDate)->endOfMonth();
                $shortName = $startDate->shortEnglishMonth;
                $monthName = $startDate->monthName;
            
                // Collect cancel data directly into arrays
                $months[] = $shortName;
                if($service_location_id && $service_location_id !== 'all'){

                    $a[] = Request::whereNotNull('owner_id')->where('service_location_id',$service_location_id)->whereBetween('created_at', [$from, $to])->where('cancel_method', '0')->whereIsCancelled(true)->count();
                    $u[] = Request::whereNotNull('owner_id')->where('service_location_id',$service_location_id)->whereBetween('created_at', [$from, $to])->where('cancel_method', '1')->whereIsCancelled(true)->count();
                    $d[] = Request::whereNotNull('owner_id')->where('service_location_id',$service_location_id)->whereBetween('created_at', [$from, $to])->where('cancel_method', '2')->whereIsCancelled(true)->count();

                }else{

                    $a[] = Request::whereNotNull('owner_id')->whereBetween('created_at', [$from, $to])->where('cancel_method', '0')->whereIsCancelled(true)->count();
                    $u[] = Request::whereNotNull('owner_id')->whereBetween('created_at', [$from, $to])->where('cancel_method', '1')->whereIsCancelled(true)->count();
                    $d[] = Request::whereNotNull('owner_id')->whereBetween('created_at', [$from, $to])->where('cancel_method', '2')->whereIsCancelled(true)->count();
                    
                }
                $earningsData['earnings']['months'][] = $monthName;

                if($service_location_id && $service_location_id !== 'all'){

                    $earningsData['earnings']['values'][] = RequestBill::whereHas('requestDetail', function ($query) use ($from,$to, $service_location_id) {
                            $query->whereNotNull('owner_id')->where('service_location_id',$service_location_id)->whereBetween('trip_start_time', [$from,$to])->whereIsCompleted(true);
                        })->sum('total_amount');
                }else{

                    $earningsData['earnings']['values'][] = RequestBill::whereHas('requestDetail', function ($query) use ($from,$to,$service_location_id) {
                            $query->whereNotNull('owner_id')->whereIn('service_location_id',get_user_location_ids(auth()->user()))->whereBetween('trip_start_time', [$from,$to])->whereIsCompleted(true);
                        })->sum('total_amount');
                }

                $startDate->addMonth();
            }
        $currency_code = get_settings('currency_code');
        $currency_symbol = get_settings('currency_symbol');
      
   
        // Query to calculate Fleet earnings for each fleet
        $fleetsEarnings = DB::table('fleets')
        ->join('requests', 'fleets.id', '=', 'requests.fleet_id')
        ->join('request_bills', 'requests.id', '=', 'request_bills.request_id')
        ->join('vehicle_types', 'fleets.vehicle_type', '=', 'vehicle_types.id')
        ->leftJoin('request_ratings', 'requests.id', '=', 'request_ratings.request_id')
        ->select(
            'fleets.id as fleet_id',
            'fleets.license_number',
            'vehicle_types.name as vehicle_type_name',
            DB::raw('FORMAT(SUM(request_bills.total_amount), 2) as total_earnings'),
            DB::raw('FORMAT(SUM(request_bills.driver_commision), 2) as total_driver_earnings'),
            DB::raw('FORMAT(SUM(request_bills.admin_commision), 2) as total_admin_earnings'),
            DB::raw('COUNT(requests.id) as total_trips'),
            DB::raw('SUM(CASE WHEN requests.is_completed = 1 THEN 1 ELSE 0 END) as completed_requests'),
            DB::raw('FORMAT(AVG(request_ratings.user_rating), 2) as average_user_rating')
        )
        ->groupBy('fleets.id', 'fleets.license_number', 'vehicle_types.name');

        $fleetsEarnings = $fleetsEarnings->whereIn('service_location_id',get_user_location_ids(auth()->user()));                            
         if($service_location_id && $service_location_id !== 'all'){
            $fleetsEarnings = $fleetsEarnings->where('service_location_id',$service_location_id)->get();
        }

// Driver earning by fleet
        // Query to calculate Fleet earnings for each fleet
        $fleetDriverEarnings = DB::table('drivers')
        ->join('requests', 'drivers.id', '=', 'requests.driver_id')
        ->join('request_bills', 'requests.id', '=', 'request_bills.request_id')
        ->leftJoin('request_ratings', 'requests.id', '=', 'request_ratings.request_id')
        ->whereNotNull('drivers.owner_id') // Add this line to filter drivers with non-null owner_id
        ->select(
            'drivers.id as driver_id',
            'drivers.name',
            DB::raw('FORMAT(SUM(request_bills.total_amount), 2) as total_earnings'),
            DB::raw('FORMAT(SUM(request_bills.driver_commision), 2) as total_driver_earnings'),
            DB::raw('FORMAT(SUM(request_bills.admin_commision), 2) as total_admin_earnings'),
            DB::raw('COUNT(requests.id) as total_trips'),
            DB::raw('SUM(CASE WHEN requests.is_completed = 1 THEN 1 ELSE 0 END) as completed_requests'),
            DB::raw('FORMAT(AVG(request_ratings.user_rating), 2) as average_user_rating')
        )
        ->groupBy('drivers.id', 'drivers.name');

        $fleetDriverEarnings = $fleetDriverEarnings->whereIn('drivers.service_location_id',get_user_location_ids(auth()->user()));                            
         if($service_location_id && $service_location_id !== 'all'){
            $fleetDriverEarnings = $fleetDriverEarnings->where('drivers.service_location_id',$service_location_id)->get();
        }

        return  response()->json([
            'earningsData' => $earningsData,
            'currency_code' => $currency_code,
            'currencySymbol' => $currency_symbol,
            'todayTrips' => $todayTrips,
            'fleetsEarnings' => $fleetsEarnings,
            'todayEarnings' => $todayEarnings,
            'overallEarnings' => $overallEarnings,
            'fleetDriverEarnings' => $fleetDriverEarnings,
        ],200);

    }

//IndividualDashboard

        public function IndividualDashboard() 
        {
            
            if(auth()->user()->hasRole('owner'))
            {
                $owner = auth()->user()->owner;

            }

        $total_fleets = Fleet::selectRaw('
                                        IFNULL(SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END),0) AS approved,
                                        IFNULL((SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS approve_percentage,
                                        IFNULL((SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS decline_percentage,
                                        IFNULL(SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END),0) AS declined,
                                        count(*) AS total
                                    ')
                                ->whereHas('user', function ($query) {
                                    $query->companyKey();
                                });
        $total_fleets = $total_fleets->where('owner_id', $owner->user_id)->first();

        $total_drivers = Driver::selectRaw('
                        IFNULL(SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END),0) AS approved,
                        IFNULL((SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS approve_percentage,
                        IFNULL((SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS decline_percentage,
                        IFNULL(SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END),0) AS declined,
                        count(*) AS total
                    ')
                ->whereHas('user', function ($query) {
                    $query->companyKey();
                });

        $total_drivers = $total_drivers->where('owner_id', $owner->id)->first();

        $total_franchise_drivers = Driver::selectRaw('
            IFNULL(SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END),0) AS approved,
            IFNULL((SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS approve_percentage,
            IFNULL((SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS decline_percentage,
            IFNULL(SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END),0) AS declined,
            count(*) AS total
        ')
        ->whereHas('user', function ($query) {
            $query->companyKey();
        });
        $total_franchise_drivers = $owner ? $total_franchise_drivers->where('driver_owner_id', $owner->id)->first() : null;

        $franchiseTodayEarnings = FranchiseEarning::where('franchise_id', $owner->id)
            ->whereDate('created_at', Carbon::today())
            ->sum('amount');

        $assignedDrivers = Driver::where('driver_owner_id', $owner->id)
            ->orWhere('owner_id', $owner->id)
            ->count();
        $remainingDrivers = $owner ? max(0, $owner->no_of_vehicle - $assignedDrivers) : 0;

        $franchiseEarnings = ['total' => Owner::sum('owner_wallet')];

        $franchiserReferralData = null;
        $isFranchiser = $owner && ($owner->owner_type == '1' || $owner->owner_type == 'franchiser');

        if ($isFranchiser && empty($owner->referal_code)) {
            $owner->referal_code = 'FR-' . strtoupper(substr(md5($owner->id . time()), 0, 8));
            $owner->save();
        }

        if ($isFranchiser) {
            $franchiseDrivers = Driver::where('driver_owner_id', $owner->id)->with(['user', 'driverDetail'])->get();
            $totalFranchiseDrivers = $franchiseDrivers->count();
            $completedRides = Request::whereIn('driver_id', $franchiseDrivers->pluck('id'))
                ->where('is_completed', 1)->count();
            $totalEarningsF = DB::table('request_bills')
                ->join('requests', 'request_bills.request_id', '=', 'requests.id')
                ->whereIn('requests.driver_id', $franchiseDrivers->pluck('id'))
                ->where('requests.is_completed', 1)
                ->sum('request_bills.driver_commision');
            $referralSettings = \App\Models\Admin\Setting::where('category', 'franchiser_referral')->pluck('value', 'name');
            $isEligible = false;
            $rewardAmount = 0;
            $progressPercentage = 0;
            $requiredTarget = 0;
            $currentProgress = 0;
            $conditionType = '';
            $rewardPerDriver = 0;
            $eligibleDriversCount = 0;
            $requiredRidesPerDriver = 0;
            if (isset($referralSettings['enable_franchiser_referral_earnings']) && $referralSettings['enable_franchiser_referral_earnings'] == '1') {
                $rewardPerDriver = $referralSettings['referral_commission_amount_for_franchiser'] ?? 0;
                $requiredRidesPerDriver = $referralSettings['franchiser_referral_condition_driver_ride_count'] ?? 0;
                foreach ($franchiseDrivers as $fd) {
                    $driverRides = Request::where('driver_id', $fd->id)->where('is_completed', 1)->count();
                    if ($driverRides >= $requiredRidesPerDriver) $eligibleDriversCount++;
                }
                $rewardAmount = $eligibleDriversCount * $rewardPerDriver;
                $isEligible = $eligibleDriversCount > 0;
                $requiredTarget = $requiredRidesPerDriver;
                $currentProgress = $completedRides;
                $progressPercentage = $totalFranchiseDrivers > 0 ? min(100, ($eligibleDriversCount / $totalFranchiseDrivers) * 100) : 0;
                $conditionType = 'ride_count';
            }
            $driversList = $franchiseDrivers->map(function($fd) use ($requiredRidesPerDriver) {
                $dRides = Request::where('driver_id', $fd->id)->where('is_completed', 1)->count();
                $dEarning = DB::table('request_bills')->join('requests', 'request_bills.request_id', '=', 'requests.id')
                    ->where('requests.driver_id', $fd->id)->where('requests.is_completed', 1)->sum('request_bills.driver_commision');
                return ['id' => $fd->id, 'name' => $fd->user->name ?? 'N/A', 'mobile' => $fd->user->mobile ?? 'N/A',
                    'completed_rides' => $dRides, 'total_earnings' => $dEarning,
                    'is_eligible' => $dRides >= $requiredRidesPerDriver, 'required_rides' => $requiredRidesPerDriver];
            });
            $franchiserReferralData = [
                'is_franchiser' => true, 'total_drivers' => $totalFranchiseDrivers,
                'eligible_drivers_count' => $eligibleDriversCount, 'completed_rides' => $completedRides,
                'total_earnings' => $totalEarningsF, 'is_eligible' => $isEligible,
                'reward_amount' => $rewardAmount, 'reward_per_driver' => $rewardPerDriver,
                'progress_percentage' => round($progressPercentage, 2), 'required_target' => $requiredTarget,
                'current_progress' => round($currentProgress, 2), 'condition_type' => $conditionType,
                'referral_type' => $referralSettings['franchiser_referral_type'] ?? '',
                'referral_enabled' => isset($referralSettings['enable_franchiser_referral_earnings']) && $referralSettings['enable_franchiser_referral_earnings'] == '1',
                'drivers' => $driversList,
            ];
        }

            // dd($owner);
            $firebaseSettings = [
                'firebase_api_key' => get_firebase_settings('firebase_api_key'),
                'firebase_auth_domain' => get_firebase_settings('firebase_auth_domain'),
                'firebase_database_url' => get_firebase_settings('firebase_database_url'),
                'firebase_project_id' => get_firebase_settings('firebase_project_id'),
                'firebase_storage_bucket' => get_firebase_settings('firebase_storage_bucket'),
                'firebase_messaging_sender_id' => get_firebase_settings('firebase_messaging_sender_id'),
                'firebase_app_id' => get_firebase_settings('firebase_app_id'),
            ];

            $today = date('Y-m-d');
            // card Datas 
            
            $driver_ids = Driver::where('owner_id', $owner->id)->pluck('id');     
            
        
            $fire_base_driver_ids = Driver::where('owner_id', $owner->id)
            ->pluck('id')
            ->map(function ($id) {
                return 'driver_' . $id;
            });
        // dd($fire_base_driver_ids);

            //Today Earnings && today trips
            $cardEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=0,request_bills.total_amount,0)),0)";
            $cashEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=1,request_bills.total_amount,0)),0)";
            $walletEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=2,request_bills.total_amount,0)),0)";
            $adminCommissionQuery = "IFNULL(ROUND(SUM(request_bills.admin_commision_with_tax), 2), 0)";
            $driverCommissionQuery = "IFNULL(SUM(request_bills.driver_commision),0)";
            $totalEarningsQuery = "$cardEarningsQuery + $cashEarningsQuery + $walletEarningsQuery";

            $todayEarnings = Request::leftJoin('request_bills', 'requests.id', '=', 'request_bills.request_id')
                            ->selectRaw("
                                {$cardEarningsQuery} AS card,
                                {$cashEarningsQuery} AS cash,
                                {$walletEarningsQuery} AS wallet,
                                {$totalEarningsQuery} AS total,
                                {$adminCommissionQuery} AS admin_commision,
                                {$driverCommissionQuery} AS driver_commision
                            ")
                            ->companyKey()
                            ->where('owner_id', $owner->id)
                            ->where('requests.is_completed', true)
                            ->whereDate('requests.trip_start_time', date('Y-m-d'))
                            ->first();


            $todayTrips = Request::companyKey()
                                        ->whereDate('created_at', $today)
                                        ->where('owner_id', $owner->id)
                                        ->selectRaw('
                                            IFNULL(SUM(CASE WHEN is_completed=1 THEN 1 ELSE 0 END), 0) AS today_completed,
                                            IFNULL(SUM(CASE WHEN is_completed=0 AND is_cancelled=0 THEN 1 ELSE 0 END), 0) AS today_scheduled,
                                            IFNULL(SUM(CASE WHEN is_cancelled=1 THEN 1 ELSE 0 END), 0) AS today_cancelled
                                        ')
                                        ->first();        


            //Over All Earnings
            $overallEarnings = Request::leftJoin('request_bills','requests.id','request_bills.request_id')
                                ->selectRaw("
                                {$cardEarningsQuery} AS card,
                                {$cashEarningsQuery} AS cash,
                                {$walletEarningsQuery} AS wallet,
                                {$totalEarningsQuery} AS total,
                                {$adminCommissionQuery} as admin_commision,
                                {$driverCommissionQuery} as driver_commision")
                                ->companyKey()
                                ->where('requests.owner_id', $owner->id)
                                ->where('requests.is_completed',true)
                                ->first();


                                $startDate = Carbon::now()->startOfYear(); // Start of the current year (January 1st)
                                $endDate = Carbon::now();
                                $earningsData=[];

                $months = [];
                $a = [];
                $u = [];
                $d = [];                          
                while ($startDate->lte($endDate))
                {
                    $from = Carbon::parse($startDate)->startOfMonth();
                    $to = Carbon::parse($startDate)->endOfMonth();
                    $shortName = $startDate->shortEnglishMonth;
                    $monthName = $startDate->monthName;
                
                    // Collect cancel data directly into arrays
                    $months[] = $shortName;
                    $a[] = Request::where('owner_id', $owner->id)->whereBetween('created_at', [$from, $to])->where('cancel_method', '0')->whereIsCancelled(true)->count();
                    $u[] = Request::where('owner_id', $owner->id)->whereBetween('created_at', [$from, $to])->where('cancel_method', '1')->whereIsCancelled(true)->count();
                    $d[] = Request::where('owner_id', $owner->id)->whereBetween('created_at', [$from, $to])->where('cancel_method', '2')->whereIsCancelled(true)->count();
                
                    $earningsData['earnings']['months'][] = $monthName;
                    $earningsData['earnings']['values'][] = RequestBill::whereHas('requestDetail', function ($query) use ($from,$to, $owner) {
                                        $query->where('owner_id', $owner->id)->whereBetween('trip_start_time', [$from,$to])->whereIsCompleted(true);
                                    })->sum('total_amount');

                    $startDate->addMonth();
                }
            $currency_code = get_settings('currency_code');
            $currency_symbol = get_settings('currency_symbol');

            // Query to calculate Fleet earnings for each fleet
            $fleetsEarnings = DB::table('fleets')
            ->join('requests', 'fleets.id', '=', 'requests.fleet_id')
            ->join('request_bills', 'requests.id', '=', 'request_bills.request_id')
            ->join('vehicle_types', 'fleets.vehicle_type', '=', 'vehicle_types.id')
            ->leftJoin('request_ratings', 'requests.id', '=', 'request_ratings.request_id')
            ->where('fleets.owner_id', $owner->user_id) // Assuming this is the correct field name
            ->select(
                'fleets.id as fleet_id',
                'fleets.license_number',
                'vehicle_types.name as vehicle_type_name',
                DB::raw('SUM(request_bills.total_amount) as total_earnings'),
                DB::raw('SUM(request_bills.driver_commision) as total_driver_earnings'),
                DB::raw('SUM(request_bills.admin_commision) as total_admin_earnings'),
                DB::raw('COUNT(requests.id) as total_trips'),
                DB::raw('SUM(CASE WHEN requests.is_completed = 1 THEN 1 ELSE 0 END) as completed_requests'),
                DB::raw('AVG(COALESCE(request_ratings.user_rating, 0)) as average_user_rating')
            )
            ->groupBy('fleets.id', 'fleets.license_number', 'vehicle_types.name')
            ->get();
        

        // Driver earning by fleet
            // Query to calculate Fleet earnings for each fleet
            $fleetDriverEarnings = DB::table('drivers')
            ->join('requests', 'drivers.id', '=', 'requests.driver_id')
            ->join('request_bills', 'requests.id', '=', 'request_bills.request_id')
            ->leftJoin('request_ratings', 'requests.id', '=', 'request_ratings.request_id')
            ->where('drivers.owner_id', $owner->id) // Assuming this is the correct field name
            ->select(
                'drivers.id as driver_id',
                'drivers.name',
                DB::raw('FORMAT(SUM(request_bills.total_amount), 2) as total_earnings'),
                DB::raw('FORMAT(SUM(request_bills.driver_commision), 2) as total_driver_earnings'),
                DB::raw('FORMAT(SUM(request_bills.admin_commision), 2) as total_admin_earnings'),
                DB::raw('COUNT(requests.id) as total_trips'),
                DB::raw('SUM(CASE WHEN requests.is_completed = 1 THEN 1 ELSE 0 END) as completed_requests'),
                DB::raw('FORMAT(AVG(request_ratings.user_rating), 2) as average_user_rating')
            )
            ->groupBy('drivers.id', 'drivers.name')
            ->get();

            $map_key = get_map_settings('google_map_key');

        // dd($fleetDriverEarnings);
        // dd($driver_ids);

            return Inertia::render('pages/owner-dashboard/individual-index', [
                'fire_base_driver_ids'=>$fire_base_driver_ids,
                'driverIds' => $driver_ids,
                'firebaseSettings'=>$firebaseSettings,
                'earningsData' => $earningsData,
                'currency_code' => $currency_code,
                'currencySymbol' => $currency_symbol,
                'todayTrips' => $todayTrips,
                'fleetsEarnings' => $fleetsEarnings,
                'todayEarnings' => $todayEarnings,
                'overallEarnings' => $overallEarnings,
                'fleetDriverEarnings' => $fleetDriverEarnings,
                'total_fleets'=> $total_fleets,
                'total_drivers'=> $total_drivers,
                'map_key'=>$map_key,
                'default_lat'=>get_settings('default_latitude'),
                'default_lng'=>get_settings('default_longitude'),
                'owner' => $owner,
                'total_franchise_drivers' => $total_franchise_drivers,
                'franchiseTodayEarnings' => $franchiseTodayEarnings,
                'remainingDrivers' => $remainingDrivers,
                'franchiseEarnings' => $franchiseEarnings,
                'franchiserReferralData' => $franchiserReferralData,
                'auth' => ['user' => auth()->user()->load('owner')],
            ]);
        }

    public function myFranchiserReferrals()
    {
        $owner = auth()->user()->owner;

        // Check if user is a franchiser
        $isFranchiser = $owner && ($owner->owner_type == '1' || $owner->owner_type == 'franchiser');

        if (!$isFranchiser) {
            abort(403, 'Access denied. Only franchisers can access this page.');
        }

        // Get currency settings
        $currency_code = get_settings('currency_code');
        $currency_symbol = get_settings('currency_symbol');

        $drivers = Driver::where('driver_owner_id', $owner->id)->with(['user', 'driverDetail'])->get();
        $totalDrivers = $drivers->count();

        // Get completed rides for all drivers under this franchiser
        $completedRides = Request::whereIn('driver_id', $drivers->pluck('id'))
            ->where('is_completed', 1)
            ->count();

        // Check referral settings to determine reward eligibility
        $referralSettings = \App\Models\Admin\Setting::where('category', 'franchiser_referral')->pluck('value', 'name');
        $isEligible = false;
        $rewardAmount = 0;
        $progressPercentage = 0;
        $requiredTarget = 0;
        $currentProgress = 0;
        $requiredTotalRides = 0;
        $rewardPerDriver = 0;
        $eligibleDriversCount = 0;
        $requiredRidesPerDriver = 0;

        if (isset($referralSettings['enable_franchiser_referral_earnings']) && $referralSettings['enable_franchiser_referral_earnings'] == '1') {
            $rewardPerDriver = $referralSettings['referral_commission_amount_for_franchiser'] ?? 0;

            // Count how many drivers have completed required rides
            $requiredRidesPerDriver = $referralSettings['franchiser_referral_condition_driver_ride_count'] ?? 0;

            foreach ($drivers as $driver) {
                $driverRides = Request::where('driver_id', $driver->id)
                    ->where('is_completed', 1)
                    ->count();

                if ($driverRides >= $requiredRidesPerDriver) {
                    $eligibleDriversCount++;
                }
            }

            // Reward = reward_per_driver x number of eligible drivers
            $rewardAmount = $eligibleDriversCount * $rewardPerDriver;
            $isEligible = $eligibleDriversCount > 0;

            // Progress tracking
            $requiredTarget = $requiredRidesPerDriver;
            $requiredTotalRides = $requiredRidesPerDriver;
            $currentProgress = $completedRides;
            $progressPercentage = $totalDrivers > 0 ? min(100, ($eligibleDriversCount / $totalDrivers) * 100) : 0;
        }

        // Get driver details with individual eligibility
        $driversList = $drivers->map(function($driver) use ($requiredRidesPerDriver) {
            $completedRides = Request::where('driver_id', $driver->id)
                ->where('is_completed', 1)
                ->count();

            $isDriverEligible = $completedRides >= $requiredRidesPerDriver;

            return [
                'id' => $driver->id,
                'name' => $driver->user->name ?? 'N/A',
                'mobile' => $driver->user->mobile ?? 'N/A',
                'completed_rides' => $completedRides,
                'is_eligible' => $isDriverEligible,
                'required_rides' => $requiredRidesPerDriver,
            ];
        });

        // Get earned referral rewards
        $totalEarnedRewards = \App\Helpers\Referral\FranchiserReferralHelper::getTotalReferralEarnings($owner->id);
        $approvedRewards = \App\Helpers\Referral\FranchiserReferralHelper::getApprovedReferralEarnings($owner->id);
        $pendingRewards = \App\Helpers\Referral\FranchiserReferralHelper::getPendingReferralEarnings($owner->id);

        // Get detailed earnings breakdown
        $referralEarnings = FranchiseEarning::where('franchise_id', $owner->id)
            ->where('type', 'referral_reward')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function($earning) {
                $driver = Driver::find($earning->driver_id);
                return [
                    'id' => $earning->id,
                    'driver_name' => $driver && $driver->user ? $driver->user->name : 'N/A',
                    'driver_mobile' => $driver && $driver->user ? $driver->user->mobile : 'N/A',
                    'amount' => $earning->amount,
                    'status' => $earning->status,
                    'description' => $earning->description,
                    'earned_at' => $earning->created_at->format('Y-m-d H:i:s'),
                ];
            });

        $franchiserData = [
            'name' => $owner->name ?? $owner->owner_name,
            'mobile' => $owner->mobile,
            'total_drivers' => $totalDrivers,
            'completed_rides' => $completedRides,
            'is_eligible' => $isEligible,
            'reward_amount' => $rewardAmount,
            'reward_per_driver' => $rewardPerDriver ?? 0,
            'eligible_drivers_count' => $eligibleDriversCount ?? 0,
            'progress_percentage' => round($progressPercentage, 2),
            'required_rides_per_driver' => $requiredTotalRides,
            'current_rides' => $completedRides,
            'drivers' => $driversList,
            'earned_rewards' => [
                'total' => $totalEarnedRewards,
                'approved' => $approvedRewards,
                'pending' => $pendingRewards,
            ],
            'referral_earnings' => $referralEarnings,
        ];

        return Inertia::render('pages/owner/myFranchiserReferrals', [
            'franchiserData' => $franchiserData,
            'currency_code' => $currency_code,
            'currency_symbol' => $currency_symbol,
        ]);
    }

}
