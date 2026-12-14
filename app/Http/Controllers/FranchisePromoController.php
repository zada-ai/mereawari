<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Base\Libraries\QueryFilter\QueryFilterContract;
use Inertia\Inertia;
use App\Models\Admin\FranchisePromo; 
use App\Models\Admin\ServiceLocation;
use App\Base\Filters\Admin\FranchisePromoFilter;
use App\Models\Request\Request as RequestModel;
use App\Base\Filters\Admin\RequestFilter;



class FranchisePromoController extends Controller
{
    public function index(){

        return Inertia::render('pages/franchise_promo/index');

    }

    public function list(QueryFilterContract $queryFilter, Request $request)
    {
        $query = FranchisePromo::query();

        $results = $queryFilter->builder($query)->customFilter(new FranchisePromoFilter)->paginate();

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    public function create(){
      
        $serviceLocations = ServiceLocation::where('active',true)->get();

        return Inertia::render('pages/franchise_promo/create',[
            'serviceLocations' => $serviceLocations,
        ]);

    }

    public function store(Request $request){
      
        $validatedData = $request->validate([
            'service_location_id' => 'required|string',
            'transport_type' => 'required|string',
            'code' => 'required|string',
            'minimum_trip_amount' => 'required|numeric',
            'maximum_discount_amount' => 'required|numeric',
            'cummulative_maximum_discount_amount' => 'required|numeric',
            'discount_percent' => 'required|numeric',
            'uses_per_user' => 'required|numeric',
            // 'user_specific' => 'required|boolean',
            'date' => 'required|string',
        ]);
        // dd( $validatedData);
        // if($validatedData['user_specific']){
        //     if(count($request->user_id) == 0){
        //         return response()->json(['message'=>'User must be selected'],422);
        //     }
        // }

        $dateRange = explode(' to ', $validatedData['date']);
        $fromDate = Carbon::parse(trim($dateRange[0]))->startOfDay()->toDateTimeString();
        $toDate = Carbon::parse(trim($dateRange[1]))->endOfDay()->toDateTimeString();
        $promo_params = [
            'transport_type' => $validatedData['transport_type'],
            'code' => $validatedData['code'],
            'minimum_trip_amount' => $validatedData['minimum_trip_amount'],
            'maximum_discount_amount' => $validatedData['maximum_discount_amount'],
            'cummulative_maximum_discount_amount' => $validatedData['cummulative_maximum_discount_amount'],
            'discount_percent' => $validatedData['discount_percent'],
            'uses_per_user' => $validatedData['uses_per_user'],
            'service_location_id' => $validatedData['service_location_id'],
            // 'user_specific' => $validatedData['user_specific'],
            'from' => $fromDate,
            'to' => $toDate,
        ];

        $promoCode = FranchisePromo::create($promo_params);
      
        return response()->json(['message' => 'Franchise Promo code created successfully.'], 201);
    }  

    public function edit(FranchisePromo $franchisePromo)
    {

        $serviceLocations = ServiceLocation::where('active',true)->get();

        return Inertia::render('pages/franchise_promo/create',[
            'serviceLocations' => $serviceLocations,
            'franchise_promo' => $franchisePromo
        ]);

    }

    public function update(Request $request, FranchisePromo $franchisePromo )
    {
        $validatedData = $request->validate([
            'service_location_id' => 'required|string',
            'transport_type' => 'required|string',
            'code' => 'required|string',
            'minimum_trip_amount' => 'required|numeric',
            'maximum_discount_amount' => 'required|numeric',
            'cummulative_maximum_discount_amount' => 'required|numeric',
            'discount_percent' => 'required|numeric',
            'uses_per_user' => 'required|numeric',
            // 'user_specific' => 'required|boolean',
            'date' => 'required|string',
        ]);

        // if($validatedData['user_specific']){
        //     if(count($request->user_id) == 0){
        //         return response()->json(['message'=>'User must be selected'],422);
        //     }
        // }

        $promoCode = $franchisePromo;

        // Parse date range
        $dateRange = explode(' to ', $validatedData['date']);
        $fromDate = Carbon::parse(trim($dateRange[0]))->startOfDay()->toDateTimeString();
        $toDate = Carbon::parse(trim($dateRange[1]))->endOfDay()->toDateTimeString();

        // Update promo code fields
        $promo_params = [
            'transport_type' => $validatedData['transport_type'],
            'code' => $validatedData['code'],
            'minimum_trip_amount' => $validatedData['minimum_trip_amount'],
            'maximum_discount_amount' => $validatedData['maximum_discount_amount'],
            'cummulative_maximum_discount_amount' => $validatedData['cummulative_maximum_discount_amount'],
            'discount_percent' => $validatedData['discount_percent'],
            'uses_per_user' => $validatedData['uses_per_user'],
            'service_location_id' => $validatedData['service_location_id'],
            // 'user_specific' => $validatedData['user_specific'],
            'from' => $fromDate,
            'to' => $toDate,
        ];
        
        // dd($promo_params);
        $promoCode->update($promo_params);

        return response()->json(['message' => 'Franchise Promo code updated successfully.'], 200);
    }

    public function destroy(FranchisePromo $franchisePromo)
    {
        $franchisePromo->delete();

        return response()->json([
            'successMessage' => 'Franchise Promo Code deleted successfully',
        ]);
    }
    public function updateStatus(Request $request)
    {
       
        FranchisePromo::where('id', $request->id)->update(['active'=> $request->status]);

        return response()->json([
            'successMessage' => 'Franchise Promo Code Status status updated successfully',
        ]);

    }

    
    public function history(FranchisePromo $franchisePromo )
    {
        $franchisePromo->discount_count = $franchisePromo->requestDetail()->where('is_completed',true)->count();
        // $promo->users = $promo->promoCodeUsers;

        // dd($franchisePromo);
        return inertia('pages/franchise_promo/history', [
            'franchise_promo_code' => $franchisePromo,
        ]);
    }

    public function historyList(QueryFilterContract $queryFilter,Request $request )
    {
        $columns = \Schema::getColumnListing('requests'); // Get all columns

        $filteredColumns = array_diff($columns, ['poly_line']); // Exclude route_coordinates

        $query = RequestModel::where('is_completed',true)
            ->select($filteredColumns)
            ->with('userDetail', 'driverDetail','requestBill')
            ->whereIn('requests.service_location_id',get_user_location_ids(auth()->user()))
            ->orderBy('created_at', 'DESC');

        
        $results = $queryFilter->builder($query)->customFilter(new RequestFilter)->paginate();

        $data = [
            'results' => $results->items(),
            'paginator' => $results,
        ];
        
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        
        return response($json, 200)->header('Content-Type', 'application/json');

    }
}
