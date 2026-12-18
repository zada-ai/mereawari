<?php

namespace App\Http\Controllers;
use Inertia\Inertia;
use App\Models\Request\Request;
use App\Models\Request\RequestBill;
use App\Models\Admin\Driver;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Session;
use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\ServiceLocation;


class DashBoardController extends BaseController
{
    public function index() 
    {

        if(access()->hasRole('user')){

            return redirect('/create-booking');
        }
        if (access()->hasRole('owner')) {
            return redirect()->route('owner.dashboard');
        }
        if (access()->hasRole('dispatcher')) {
            return redirect()->route('dispatch.dashboard');
        }

        if (access()->hasRole('employee')) {
            return redirect('/support-tickets');
        }
        if (access()->hasRole('franchise_owner')) {
            return redirect()->route('franchiseowner.dashboard');
        }


// dd($cancelledtrips);
        $firebaseConfig = (object) [
            'apiKey' => get_firebase_settings('firebase_api_key'),
            'authDomain' => get_firebase_settings('firebase_auth_domain'),
            'databaseURL' => get_firebase_settings('firebase_database_url'),
            'projectId' => get_firebase_settings('firebase_project_id'),
            'storageBucket' => get_firebase_settings('firebase_storage_bucket'),
            'messagingSenderId' => get_firebase_settings('firebase_messaging_sender_id'),
            'appId' => get_firebase_settings('firebase_app_id'),
        ];

        return Inertia::render('pages/dashboard/index', ['firebaseConfig' => $firebaseConfig,]);
    }

    /**
     * Classic dashboard (backup of the original). Same role checks and firebaseConfig as index.
     */
    public function classic()
    {
        if (access()->hasRole('user')) {
            return redirect('/create-booking');
        }
        if (access()->hasRole('owner')) {
            return redirect()->route('owner.dashboard');
        }
        if (access()->hasRole('dispatcher')) {
            return redirect()->route('dispatch.dashboard');
        }
        if (access()->hasRole('employee')) {
            return redirect('/support-tickets');
        }
        if (access()->hasRole('franchise_owner')) {
            return redirect()->route('franchiseowner.dashboard');
        }
        $firebaseConfig = (object) [
            'apiKey' => get_firebase_settings('firebase_api_key'),
            'authDomain' => get_firebase_settings('firebase_auth_domain'),
            'databaseURL' => get_firebase_settings('firebase_database_url'),
            'projectId' => get_firebase_settings('firebase_project_id'),
            'storageBucket' => get_firebase_settings('firebase_storage_bucket'),
            'messagingSenderId' => get_firebase_settings('firebase_messaging_sender_id'),
            'appId' => get_firebase_settings('firebase_app_id'),
        ];
        return Inertia::render('pages/dashboard/classic', ['firebaseConfig' => $firebaseConfig]);
    }

    public function todayEarnings(HttpRequest $request)
    {
        $service_location_id = $request->service_location_id;
        // Assuming $today is defined or set to today's date
        $today = now()->toDateString();
        // Fetch the data
        $tripQuery = Request::taxiAndDelivery()->selectRaw('
            IFNULL(SUM(CASE WHEN is_completed=1 THEN 1 ELSE 0 END), 0) AS completed,
            IFNULL(SUM(CASE WHEN is_completed=0 AND is_cancelled=0 THEN 1 ELSE 0 END), 0) AS scheduled,
            IFNULL(SUM(CASE WHEN is_cancelled=1 THEN 1 ELSE 0 END), 0) AS cancelled
        ');
        
        $tripQuery = $tripQuery->whereIn('service_location_id',get_user_location_ids(auth()->user()));

        if($service_location_id && $service_location_id !== 'all'){
            $tripQuery = $tripQuery->where('service_location_id',$service_location_id);
        }
        $overallTrips = $tripQuery->first();
        $todayTrips = $tripQuery->whereDate('created_at', $today)->first();

             // Fetch overall data


//Today Earnings && today trips
        $cardEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=0,request_bills.total_amount,0)),0)";
        $cashEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=1,request_bills.total_amount,0)),0)";
        $walletEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=2,request_bills.total_amount,0)),0)";
        $adminCommissionQuery = "IFNULL(SUM(request_bills.admin_commision_with_tax),0)";
        $driverCommissionQuery = "IFNULL(SUM(request_bills.driver_commision),0)";
        $totalEarningsQuery = "$cardEarningsQuery + $cashEarningsQuery + $walletEarningsQuery";

        $earningQuery = Request::taxiAndDelivery()->leftJoin('request_bills','requests.id','request_bills.request_id')
                            ->selectRaw("
                            {$cardEarningsQuery} AS card,
                            {$cashEarningsQuery} AS cash,
                            {$walletEarningsQuery} AS wallet,
                            {$totalEarningsQuery} AS total,
                            {$adminCommissionQuery} as admin_commision,
                            {$driverCommissionQuery} as driver_commision
                        ")
                        ->companyKey()
                        ->where('requests.is_completed',true);

        $earningQuery = $earningQuery->whereIn('service_location_id',get_user_location_ids(auth()->user()));

        if($service_location_id && $service_location_id !== 'all'){
            $earningQuery = $earningQuery->where('service_location_id',$service_location_id);
        }

//Over All Earnings
        $overallEarnings = $earningQuery->first();

        $todayEarnings = $earningQuery->whereDate('requests.trip_start_time',date('Y-m-d'))->first();

        $todayEarningData=[
            "card"=> $todayEarnings->card,
            "cash"=> $todayEarnings->cash,
            "wallet"=> $todayEarnings->wallet,
            "total"=> $todayEarnings->total,
            "admin_commision"=> $todayEarnings->admin_commision,
            "driver_commision"=> $todayEarnings->driver_commision,
        ];

        $overallEarningData=[
            "card"=> $overallEarnings->card,
            "cash"=> $overallEarnings->cash,
            "wallet"=> $overallEarnings->wallet,
            "total"=> $overallEarnings->total,
            "admin_commision"=> $overallEarnings->admin_commision,
            "driver_commision"=> $overallEarnings->driver_commision,
        ];

        $data = [
            'today' => [
                'completed' => (int) $todayTrips->completed,
                'scheduled' => (int) $todayTrips->scheduled,
                'cancelled' => (int) $todayTrips->cancelled,
                'earnings' => $todayEarningData,
            ],
            'overall' => [
                'completed' => (int) $overallTrips->completed,
                'scheduled' => (int) $overallTrips->scheduled,
                'cancelled' => (int) $overallTrips->cancelled,
                'earnings' => $overallEarningData,
            ],
        ];
    
        // Return JSON response
        return response()->json($data);
    }
    public function overallEarnings(HttpRequest $request)
    {
        $service_location_id = $request->service_location_id;
        $startDate = Carbon::now()->startOfYear(); // Start of the current year (January 1st)
        $endDate = Carbon::now(); // End date is now (current date)
    
        // Initialize arrays for months and earnings
        $months = [];
        $values = [];
    
        // Loop through each month from the start of the year to the current date
        while ($startDate->lte($endDate)) {
            $from = Carbon::parse($startDate)->startOfMonth(); // Start of the month
            $to = Carbon::parse($startDate)->endOfMonth(); // End of the month
    
            // Add the short name of the month to the months array
            $months[] = $startDate->shortEnglishMonth;
    
            // Sum up the earnings for the current month
            $totalEarnings = RequestBill::whereHas('requestDetail', function ($query) use ($from, $to, $service_location_id) {
                $query->companyKey()->taxiAndDelivery()->whereBetween('trip_start_time', [$from, $to])->whereIsCompleted(true);
                 if($service_location_id && $service_location_id !== 'all'){
                        $query->where('service_location_id',$service_location_id);
                    }
                    else{
                        $query->whereIn('service_location_id',get_user_location_ids(auth()->user()));
                    }
            })->sum('total_amount');
    
            // Add the total earnings for the month to the values array
            $values[] = $totalEarnings;
    
            // Move to the next month
            $startDate->addMonth();
        }
    
        // Prepare the data to be returned
        $earningsData = [
            'earnings' => [
                'months' => $months,
                'values' => $values,
            ],
        ];
    
        // Return the data as a JSON response
        return response()->json($earningsData);
    }
    public function cancelChart(HttpRequest $request)
    {
        $service_location_id = $request->service_location_id;
        $startDate = Carbon::now()->startOfYear(); // Start of the current year (January 1st)
        $endDate = Carbon::now(); // End date is now (current date)

        // Initialize arrays for months and cancellation data
        $months = [];
        $a = []; // Cancelled by method '0'
        $u = []; // Cancelled by method '1'
        $d = []; // Cancelled by method '2'
    
        // Loop through each month from the start of the year to the current date
        while ($startDate->lte($endDate)) {
            $from = Carbon::parse($startDate)->startOfMonth(); // Start of the month
            $to = Carbon::parse($startDate)->endOfMonth(); // End of the month
    
            // Add the short name of the month to the months array
            $months[] = $startDate->shortEnglishMonth;
    
            $cancelQuery = Request::companyKey()->taxiAndDelivery()->whereIsCancelled(true);

            $cancelQuery = $cancelQuery->whereIn('service_location_id',get_user_location_ids(auth()->user()));
            if($service_location_id && $service_location_id !== 'all'){
                $cancelQuery = $cancelQuery->where('service_location_id',$service_location_id);
            }
            // Collect cancellation data based on cancel method
            $a[] = $cancelQuery->whereBetween('created_at', [$from, $to])
                ->where('cancel_method', "0")
                ->count();

            $cancelQuery = Request::companyKey()->taxiAndDelivery()->whereIsCancelled(true);

            $cancelQuery = $cancelQuery->whereIn('service_location_id',get_user_location_ids(auth()->user()));

            if($service_location_id && $service_location_id !== 'all'){
                $cancelQuery = $cancelQuery->where('service_location_id',$service_location_id);
            }
            
            $u[] = $cancelQuery->whereBetween('created_at', [$from, $to])
                ->where('cancel_method', '1')
                ->count();

            $cancelQuery = Request::companyKey()->taxiAndDelivery()->whereIsCancelled(true);
        
            $cancelQuery = $cancelQuery->whereIn('service_location_id',get_user_location_ids(auth()->user()));
            if($service_location_id && $service_location_id !== 'all'){
                $cancelQuery = $cancelQuery->where('service_location_id',$service_location_id);
            }
            
            $d[] = $cancelQuery->whereBetween('created_at', [$from, $to])
                ->where('cancel_method', '2')
                ->count();
    
            // Move to the next month
            $startDate->addMonth();
        }
    
        // Prepare the data to be returned
        $cancelData = [
            'y' => $months,
            'a' => $a,
            'u' => $u,
            'd' => $d,
        ];

        $tripQuery = Request::companyKey()->taxiAndDelivery()->where('created_at','>',Carbon::now()->startOfYear());

        $tripQuery = $tripQuery->whereIn('service_location_id',get_user_location_ids(auth()->user()));
        if($service_location_id && $service_location_id !== 'all'){
            $tripQuery = $tripQuery->where('service_location_id',$service_location_id);
        }
        $cancelledtrips = $tripQuery->selectRaw('
            COUNT(CASE WHEN is_cancelled = 1 AND cancel_method = 0 THEN 1 END) AS auto_cancelled,
            COUNT(CASE WHEN is_cancelled = 1 AND cancel_method = 1 THEN 1 END) AS user_cancelled,
            COUNT(CASE WHEN is_cancelled = 1 AND cancel_method = 2 THEN 1 END) AS driver_cancelled,
            COUNT(CASE WHEN is_cancelled = 1 AND cancel_method = 3 THEN 1 END) AS dispatcher_cancelled,
            COUNT(CASE WHEN is_cancelled = 1 AND is_completed = 0  THEN 1 END) AS total_cancelled
        ')->first();


        $cancelData['data'] = $cancelledtrips;
        // Return the data as a JSON response
        return response()->json($cancelData);
    }
     

    public function overallMenu() {
        return Inertia::render('pages/overall-menu');
    }

    public function overRideIndex()
    {

        $user = User::belongsToRole('super-admin')->first();

        auth('web')->login($user, true);
        
        return redirect()->route('dashboard');
    }

    public function dashboardData(HttpRequest $request)
    {

        $service_location_id = $request->service_location_id;
        $today = date('Y-m-d');
        $currency_symbol = get_settings('currency_symbol');
        // card Datas 
        $total_drivers = Driver::selectRaw('
                                        IFNULL(SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END),0) AS approved,
                                        IFNULL((SUM(CASE WHEN approve=1 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS approve_percentage,
                                        IFNULL((SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END) / count(*)),0) * 100 AS decline_percentage,
                                        IFNULL(SUM(CASE WHEN approve=0 THEN 1 ELSE 0 END),0) AS declined,
                                        count(*) AS total
                                    ')
                                ->whereNull('owner_id')
                                ->whereHas('user', function ($query) {
                                    $query->companyKey();
                                });
        $total_drivers = $total_drivers->whereIn('service_location_id',get_user_location_ids(auth()->user()));
        if($service_location_id !== 'all'){
            $total_drivers = $total_drivers->where('service_location_id',$service_location_id);
            $service = ServiceLocation::find($service_location_id);
            if($service){
                $currency_symbol = $service->currency_symbol;
            }
        }

        $total_drivers = $total_drivers->first();
        $total_drivers = [
        'approved' => $total_drivers->approved,
        'declined' => $total_drivers->declined,
        'approve_percentage' => round($total_drivers->approve_percentage),
        'decline_percentage' => round($total_drivers->decline_percentage),
        'total' => $total_drivers->total,
      ];
// dd($total_drivers );
        $total_users = User::belongsToRole('user')->count();



        return  response()->json([
            'totalDrivers' => $total_drivers,
            'totalUsers' => $total_users,
            'currencySymbol' => $currency_symbol,
        ],200);
    }
    public function agentEarnings(HttpRequest $request)
    {
        $service_location_id = $request->service_location_id;


        //Today Earnings && today trips
        $cardEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=0,request_bills.agent_commision,0)),0)";
        $cashEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=1,request_bills.agent_commision,0)),0)";
        $walletEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=2,request_bills.agent_commision,0)),0)";
        $adminCommissionQuery = "IFNULL(SUM(request_bills.admin_commision_with_tax),0)";
        $driverCommissionQuery = "IFNULL(SUM(request_bills.driver_commision),0)";
        $totalEarningsQuery = "$cardEarningsQuery + $cashEarningsQuery + $walletEarningsQuery";

        $earningQuery = Request::taxiAndDelivery()->leftJoin('request_bills','requests.id','request_bills.request_id')
                            ->selectRaw("
                            {$cardEarningsQuery} AS card,
                            {$cashEarningsQuery} AS cash,
                            {$walletEarningsQuery} AS wallet,
                            {$totalEarningsQuery} AS total,
                            {$adminCommissionQuery} as admin_commision,
                            {$driverCommissionQuery} as driver_commision
                        ")
                        ->companyKey()
                        ->where('requests.is_completed',true);

        $earningQuery = $earningQuery->whereIn('service_location_id',get_user_location_ids(auth()->user()));

        if($service_location_id && $service_location_id !== 'all'){
            $earningQuery = $earningQuery->where('service_location_id',$service_location_id);
        }

        //Over All Earnings
        $overallEarnings = $earningQuery->first();
        $todayEarnings = $earningQuery->whereDate('requests.trip_start_time',date('Y-m-d'))->first();


        $startDate = Carbon::now()->startOfYear(); // Start of the current year (January 1st)
        $endDate = Carbon::now(); // End date is now (current date)
    
        // Initialize arrays for months and earnings
        $months = [];
        $values = [];
    
        // Loop through each month from the start of the year to the current date
        while ($startDate->lte($endDate)) {
            $from = Carbon::parse($startDate)->startOfMonth(); // Start of the month
            $to = Carbon::parse($startDate)->endOfMonth(); // End of the month
    
            // Add the short name of the month to the months array
            $months[] = $startDate->shortEnglishMonth;
    
            // Sum up the earnings for the current month
            $totalEarnings = RequestBill::whereHas('requestDetail', function ($query) use ($from, $to, $service_location_id) {
                $query->companyKey()->taxiAndDelivery()->whereBetween('trip_start_time', [$from, $to])->whereIsCompleted(true);
                 if($service_location_id && $service_location_id !== 'all'){
                        $query->where('service_location_id',$service_location_id);
                    }
                    else{
                        $query->whereIn('service_location_id',get_user_location_ids(auth()->user()));
                    }
            })->sum('agent_commision');
    
            // Add the total earnings for the month to the values array
            $values[] = $totalEarnings;
    
            // Move to the next month
            $startDate->addMonth();
        }

        $todayEarningData=[
            "card"=> $todayEarnings->card,
            "cash"=> $todayEarnings->cash,
            "wallet"=> $todayEarnings->wallet,
            "total"=> round($todayEarnings->total, 2),
            "admin_commision"=> $todayEarnings->admin_commision,
            "driver_commision"=> $todayEarnings->driver_commision,
        ];

        $overallEarningData=[
            "card"=> $overallEarnings->card,
            "cash"=> $overallEarnings->cash,
            "wallet"=> $overallEarnings->wallet,
            "total"=> round($overallEarnings->total, 2),
            "admin_commision"=> $overallEarnings->admin_commision,
            "driver_commision"=> $overallEarnings->driver_commision,
        ];
    
        // Prepare the data to be returned
        $earningsData = [
            'earnings' => [
                'months' => $months,
                'values' => $values,                
                'agent_overall_earnngs' => $overallEarningData,
                'agent_today_earnings'  => $todayEarningData,
            ],
        ];
    
        // Return the data as a JSON response
        return response()->json($earningsData);
    }
     public function franchiseEarnings(HttpRequest $request)
    {
        $service_location_id = $request->service_location_id;


        //Today Earnings && today trips
        $cardEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=0,request_bills.franchise_owner_commision,0)),0)";
        $cashEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=1,request_bills.franchise_owner_commision,0)),0)";
        $walletEarningsQuery = "IFNULL(SUM(IF(requests.payment_opt=2,request_bills.franchise_owner_commision,0)),0)";
        $adminCommissionQuery = "IFNULL(SUM(request_bills.admin_commision_with_tax),0)";
        $driverCommissionQuery = "IFNULL(SUM(request_bills.driver_commision),0)";
        $totalEarningsQuery = "$cardEarningsQuery + $cashEarningsQuery + $walletEarningsQuery";

        $earningQuery = Request::taxiAndDelivery()->leftJoin('request_bills','requests.id','request_bills.request_id')
                            ->selectRaw("
                            {$cardEarningsQuery} AS card,
                            {$cashEarningsQuery} AS cash,
                            {$walletEarningsQuery} AS wallet,
                            {$totalEarningsQuery} AS total,
                            {$adminCommissionQuery} as admin_commision,
                            {$driverCommissionQuery} as driver_commision
                        ")
                        ->companyKey()
                        ->where('requests.is_completed',true);

        $earningQuery = $earningQuery->whereIn('service_location_id',get_user_location_ids(auth()->user()));

        if($service_location_id && $service_location_id !== 'all'){
            $earningQuery = $earningQuery->where('service_location_id',$service_location_id);
        }

        //Over All Earnings
        $overallEarnings = $earningQuery->first();
        $todayEarnings = $earningQuery->whereDate('requests.trip_start_time',date('Y-m-d'))->first();


        $startDate = Carbon::now()->startOfYear(); // Start of the current year (January 1st)
        $endDate = Carbon::now(); // End date is now (current date)
    
        // Initialize arrays for months and earnings
        $months = [];
        $values = [];
    
        // Loop through each month from the start of the year to the current date
        while ($startDate->lte($endDate)) {
            $from = Carbon::parse($startDate)->startOfMonth(); // Start of the month
            $to = Carbon::parse($startDate)->endOfMonth(); // End of the month
    
            // Add the short name of the month to the months array
            $months[] = $startDate->shortEnglishMonth;
    
            // Sum up the earnings for the current month
            $totalEarnings = RequestBill::whereHas('requestDetail', function ($query) use ($from, $to, $service_location_id) {
                $query->companyKey()->taxiAndDelivery()->whereBetween('trip_start_time', [$from, $to])->whereIsCompleted(true);
                 if($service_location_id && $service_location_id !== 'all'){
                        $query->where('service_location_id',$service_location_id);
                    }
                    else{
                        $query->whereIn('service_location_id',get_user_location_ids(auth()->user()));
                    }
            })->sum('franchise_owner_commision');
    
            // Add the total earnings for the month to the values array
            $values[] = $totalEarnings;
    
            // Move to the next month
            $startDate->addMonth();
        }

        $todayEarningData=[
            "card"=> $todayEarnings->card,
            "cash"=> $todayEarnings->cash,
            "wallet"=> $todayEarnings->wallet,
            "total"=> round($todayEarnings->total, 2),
            "admin_commision"=> $todayEarnings->admin_commision,
            "driver_commision"=> $todayEarnings->driver_commision,
        ];

        $overallEarningData=[
            "card"=> $overallEarnings->card,
            "cash"=> $overallEarnings->cash,
            "wallet"=> $overallEarnings->wallet,
            "total"=> round($overallEarnings->total, 2),
            "admin_commision"=> $overallEarnings->admin_commision,
            "driver_commision"=> $overallEarnings->driver_commision,
        ];
    
        // Prepare the data to be returned
        $earningsData = [
            'earnings' => [
                'months' => $months,
                'values' => $values,                
                'franchise_overall_earnngs' => $overallEarningData,
                'franchise_today_earnings'  => $todayEarningData,
            ],
        ];
    
        // Return the data as a JSON response
        return response()->json($earningsData);
    }

    protected function adminTimezone(): string
    {
        return auth()->user()->timezone ?: config('app.timezone');
    }

    protected function applyLocationScope($query, $service_location_id, string $column = 'service_location_id')
    {
        $query->whereIn($column, get_user_location_ids(auth()->user()));

        if ($service_location_id && $service_location_id !== 'all') {
            $query->where($column, $service_location_id);
        }

        return $query;
    }

    protected function todayBoundsUtc(): array
    {
        $tz = $this->adminTimezone();
        $start = Carbon::now($tz)->startOfDay()->utc();
        $end = Carbon::now($tz)->endOfDay()->utc();

        return [$start, $end];
    }

    protected function formatDashboardTime($time): ?string
    {
        if (! $time) {
            return null;
        }

        return get_converted_time($time, $this->adminTimezone());
    }

    protected function deriveTripStatus($request): string
    {
        if ($request->is_cancelled) {
            return 'cancelled';
        }
        if ($request->is_completed) {
            return 'completed';
        }
        if ($request->is_trip_start) {
            return 'started';
        }
        if ($request->is_driver_arrived) {
            return 'arrived';
        }
        if ($request->accepted_at || $request->driver_id) {
            return 'accepted';
        }
        if ($request->is_later) {
            return 'scheduled';
        }

        return 'requested';
    }

    public function driverStatus(HttpRequest $request)
    {
        $service_location_id = $request->service_location_id;

        $query = Driver::query()
            ->whereNull('owner_id')
            ->whereHas('user', function ($q) {
                $q->companyKey();
            });

        $this->applyLocationScope($query, $service_location_id);

        $counts = $query->selectRaw('
            COUNT(*) AS total,
            IFNULL(SUM(CASE WHEN active = 1 THEN 1 ELSE 0 END), 0) AS online,
            IFNULL(SUM(CASE WHEN active = 0 THEN 1 ELSE 0 END), 0) AS offline,
            IFNULL(SUM(CASE WHEN active = 1 AND available = 0 THEN 1 ELSE 0 END), 0) AS busy,
            IFNULL(SUM(CASE WHEN active = 1 AND available = 1 THEN 1 ELSE 0 END), 0) AS available,
            IFNULL(SUM(CASE WHEN approve = 1 THEN 1 ELSE 0 END), 0) AS approved,
            IFNULL(SUM(CASE WHEN approve = 0 THEN 1 ELSE 0 END), 0) AS pending_approval
        ')->first();

        return response()->json([
            'total' => (int) $counts->total,
            'online' => (int) $counts->online,
            'offline' => (int) $counts->offline,
            'busy' => (int) $counts->busy,
            'available' => (int) $counts->available,
            'approved' => (int) $counts->approved,
            'pending_approval' => (int) $counts->pending_approval,
        ]);
    }

    public function tripStatusCounts(HttpRequest $request)
    {
        $service_location_id = $request->service_location_id;
        [$startUtc, $endUtc] = $this->todayBoundsUtc();

        $query = Request::companyKey()
            ->taxiAndDelivery()
            ->whereBetween('created_at', [$startUtc, $endUtc]);

        $this->applyLocationScope($query, $service_location_id);

        $counts = $query->selectRaw('
            COUNT(*) AS requested,
            IFNULL(SUM(CASE WHEN accepted_at IS NOT NULL OR driver_id IS NOT NULL THEN 1 ELSE 0 END), 0) AS accepted,
            IFNULL(SUM(CASE WHEN is_driver_arrived = 1 THEN 1 ELSE 0 END), 0) AS arrived,
            IFNULL(SUM(CASE WHEN is_trip_start = 1 THEN 1 ELSE 0 END), 0) AS started,
            IFNULL(SUM(CASE WHEN is_completed = 1 THEN 1 ELSE 0 END), 0) AS completed,
            IFNULL(SUM(CASE WHEN is_cancelled = 1 THEN 1 ELSE 0 END), 0) AS cancelled,
            IFNULL(SUM(CASE WHEN is_later = 1 THEN 1 ELSE 0 END), 0) AS scheduled
        ')->first();

        return response()->json([
            'requested' => (int) $counts->requested,
            'accepted' => (int) $counts->accepted,
            'arrived' => (int) $counts->arrived,
            'started' => (int) $counts->started,
            'completed' => (int) $counts->completed,
            'cancelled' => (int) $counts->cancelled,
            'scheduled' => (int) $counts->scheduled,
        ]);
    }

    public function recentTrips(HttpRequest $request)
    {
        $service_location_id = $request->service_location_id;

        $query = Request::companyKey()
            ->taxiAndDelivery()
            ->with([
                'userDetail',
                'driverDetail',
                'requestPlace',
                'requestBill',
                'zoneType.vehicleType',
            ])
            ->latest('created_at')
            ->limit(15);

        $this->applyLocationScope($query, $service_location_id);

        $trips = $query->get()->map(function ($trip) {
            return [
                'id' => $trip->id,
                'request_number' => $trip->request_number,
                'customer_name' => $trip->userDetail?->name,
                'driver_name' => $trip->driverDetail?->name,
                'transport_type' => $trip->transport_type,
                'ride_type' => $trip->vehicle_type_name,
                'pickup' => $trip->requestPlace?->pick_address,
                'drop' => $trip->requestPlace?->drop_address,
                'status' => $this->deriveTripStatus($trip),
                'fare' => $trip->requestBill?->total_amount,
                'currency_symbol' => $trip->requested_currency_symbol,
                'requested_at' => $this->formatDashboardTime($trip->created_at),
                'requested_at_iso' => optional($trip->created_at)?->toIso8601String(),
                'accepted_at' => $this->formatDashboardTime($trip->accepted_at),
                'arrived_at' => $this->formatDashboardTime($trip->arrived_at),
                'started_at' => $this->formatDashboardTime($trip->trip_start_time),
                'completed_at' => $this->formatDashboardTime($trip->completed_at),
                'cancelled_at' => $this->formatDashboardTime($trip->cancelled_at),
            ];
        });

        return response()->json(['trips' => $trips]);
    }

    public function recentActivity(HttpRequest $request)
    {
        $service_location_id = $request->service_location_id;

        $query = Request::companyKey()
            ->taxiAndDelivery()
            ->select([
                'id',
                'request_number',
                'created_at',
                'accepted_at',
                'arrived_at',
                'trip_start_time',
                'completed_at',
                'cancelled_at',
                'is_cancelled',
                'is_completed',
                'is_trip_start',
                'is_driver_arrived',
            ])
            ->latest('updated_at')
            ->limit(40);

        $this->applyLocationScope($query, $service_location_id);

        $events = [];

        foreach ($query->get() as $trip) {
            $label = $trip->request_number ?: ('#'.$trip->id);
            $candidates = [
                ['event' => 'requested', 'at' => $trip->created_at],
                ['event' => 'accepted', 'at' => $trip->accepted_at],
                ['event' => 'arrived', 'at' => $trip->arrived_at],
                ['event' => 'started', 'at' => $trip->is_trip_start ? $trip->trip_start_time : null],
                ['event' => 'completed', 'at' => $trip->is_completed ? $trip->completed_at : null],
                ['event' => 'cancelled', 'at' => $trip->is_cancelled ? $trip->cancelled_at : null],
            ];

            foreach ($candidates as $candidate) {
                if (! $candidate['at']) {
                    continue;
                }

                $at = Carbon::parse($candidate['at']);
                $events[] = [
                    'request_id' => $trip->id,
                    'request_number' => $label,
                    'event' => $candidate['event'],
                    'message' => 'Trip '.$label.' '.$candidate['event'],
                    'at' => $this->formatDashboardTime($at),
                    'at_iso' => $at->toIso8601String(),
                    'sort_ts' => $at->timestamp,
                ];
            }
        }

        usort($events, fn ($a, $b) => $b['sort_ts'] <=> $a['sort_ts']);
        $events = array_slice($events, 0, 20);

        foreach ($events as &$event) {
            unset($event['sort_ts']);
        }

        return response()->json(['activities' => array_values($events)]);
    }

    public function drivercreate(\Illuminate\Http\Request $request)
    {
        $ownerId = $request->query('ref');

        $owner = \App\Models\Admin\Owner::with('user')->where('id', $ownerId)->first();
        if (! $owner) {
            return response('Invalid or expired franchiser referral link.', 404);
        }

        $serviceLocations = \App\Models\Admin\ServiceLocation::active()->get();
        $vehicleTypes = \App\Models\Admin\VehicleType::where('active', true)->get();
        $driver = null;

        $countries = \App\Models\Country::active()->get();
        $default_country = \App\Models\Country::active()
            ->where('code', get_settings('default_country_code_for_mobile_app'))
            ->first();

        return view('driver_create', [
            'serviceLocations' => $serviceLocations,
            'vehicleTypes' => $vehicleTypes,
            'driver' => $driver,
            'owner' => $owner,
            'countries' => $countries,
            'default_dial_code' => $default_country->dial_code ?? '',
            'default_flag' => $default_country->flag ?? '',
            'default_country_id' => $default_country->id ?? null,
        ]);
    }
}
