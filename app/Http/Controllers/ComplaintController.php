<?php

namespace App\Http\Controllers;
use Inertia\Inertia;
use App\Models\Admin\Complaint;
use Illuminate\Http\Request;

class ComplaintController extends Controller
{

   
    public function userGeneralComplaint()
    {
        return Inertia::render('pages/user_complaint/general_complaint/index');
    }

    public function list()
    {
        // Get complaints where user_id is not null and order by created_at in descending order
        $results = Complaint::whereNotNull('user_id')->whereNull('request_id')
                    ->orderBy('created_at', 'desc')  // Order by created_at in descending order
                    ->paginate();
    
        return response()->json([
            'results' => $results->items(),  // Paginated items
            'paginator' => $results,         // Full pagination details (current page, total pages, etc.)
        ]);
    }
    
    public function taken(Complaint $complaint)
    {
        $complaint->update(['status'=>request()->status]);

        return response()->json([
            'successMessage' => 'user created successfully.',
        ], 201);
    }
    public function userRequestComplaint() {
        return Inertia::render('pages/user_complaint/request_complaint/index');
    }
    public function requestList()
    {
        $results = $this->paginateRequestComplaints(
            Complaint::whereNotNull('user_id')->whereNotNull('request_id')
        );

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }  

    
    public function driverGeneralComplaint() {
        return Inertia::render('pages/driver_complaint/general_complaint/index');
    }


    public function driverList()
    {
        // Get complaints where user_id is not null and order by created_at in descending order
        $results = Complaint::whereNotNull('driver_id')->whereNull('request_id')
                    ->orderBy('created_at', 'desc')  // Order by created_at in descending order
                    ->paginate();
    
        return response()->json([
            'results' => $results->items(),  // Paginated items
            'paginator' => $results,         // Full pagination details (current page, total pages, etc.)
        ]);
    }

    public function driverRequestComplaint() {
        return Inertia::render('pages/driver_complaint/request_complaint/index');
    }

//driverRequestList
    public function driverRequestList()
    {
        $results = $this->paginateRequestComplaints(
            Complaint::whereNotNull('driver_id')->whereNotNull('request_id')
        );

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }  
    public function ownerGeneralComplaint() {
        return Inertia::render('pages/owner_complaint/general_complaint/index');
    }
    public function ownerList()
    {
        // Get complaints where user_id is not null and order by created_at in descending order
        $results = Complaint::whereNotNull('owner_id')->whereNull('request_id')
                    ->orderBy('created_at', 'desc')  // Order by created_at in descending order
                    ->paginate();
    
        return response()->json([
            'results' => $results->items(),  // Paginated items
            'paginator' => $results,         // Full pagination details (current page, total pages, etc.)
        ]);
    }


    public function ownerRequestComplaint()
    {
        return Inertia::render('pages/owner_complaint/request_complaint/index');
    }
    // /OwnerRequestList
    public function OwnerRequestList()
    {
        $results = $this->paginateRequestComplaints(
            Complaint::whereNotNull('owner_id')->whereNotNull('request_id')
        );

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    /**
     * Request-linked complaints with optional transport_type / food filters.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\Admin\Complaint>  $query
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    private function paginateRequestComplaints($query)
    {
        $transportType = request()->string('transport_type')->toString();
        $foodOnly = request()->boolean('food_only');

        $query = $query
            ->with(['requestDetail:id,request_number,transport_type,food_order_id'])
            ->when($transportType !== '', function ($q) use ($transportType) {
                $q->where(function ($inner) use ($transportType) {
                    $inner->where('transport_type', $transportType)
                        ->orWhereHas('requestDetail', function ($req) use ($transportType) {
                            $req->where('transport_type', $transportType);
                        });
                });
            })
            ->when($foodOnly, function ($q) {
                $q->where(function ($inner) {
                    $inner->where('transport_type', 'food')
                        ->orWhereHas('requestDetail', function ($req) {
                            $req->where('transport_type', 'food')
                                ->orWhereNotNull('food_order_id');
                        });
                });
            })
            ->orderBy('created_at', 'desc');

        $paginator = $query->paginate();

        $paginator->getCollection()->transform(function (Complaint $complaint) {
            $request = $complaint->requestDetail;
            $complaint->setAttribute('request_transport_type', $request?->transport_type ?? $complaint->transport_type);
            $complaint->setAttribute('food_order_id', $request?->food_order_id);

            return $complaint;
        });

        return $paginator;
    }
}
