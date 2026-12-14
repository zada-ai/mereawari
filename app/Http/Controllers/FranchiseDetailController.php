<?php

namespace App\Http\Controllers;
use Inertia\Inertia;
use App\Models\Admin\ServiceLocation;
use Illuminate\Http\Request;
use App\Models\Country;
use App\Models\Role;
use App\Models\User;
use App\Base\Services\ImageUploader\ImageUploaderContract;
use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Admin\FranchiseDetail;
use App\Base\Libraries\QueryFilter\QueryFilterContract;
use App\Base\Filters\Master\CommonMasterFilter;
use App\Base\Filters\Admin\AdminFilter;
use Illuminate\Support\Facades\Storage;

class FranchiseDetailController extends BaseController
{
    protected $imageUploader;
    protected $user;

    public function __construct(ImageUploaderContract $imageUploader, User $user)
    {
        $this->imageUploader = $imageUploader;
        $this->user = $user;
    }
    public function index() 
    {
        return Inertia::render('pages/franchises/index',['app_for'=>env('APP_FOR')]);
    }
    public function list(QueryFilterContract $queryFilter, Request $request)
    {
        
        $query = FranchiseDetail::where('created_by', auth()->user()->id);

        $results = $queryFilter->builder($query)->customFilter(new AdminFilter)->paginate();        // dd($results);

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }
    public function create() 
    {
            $serviceLocations = ServiceLocation::active()->get();
            $countries = Country::active()->get();

            $rolesNotTodisplay = ['owner','user', 'driver','super-admin','dispatcher'];

             // Fetch roles created by the authenticated user
            $roles = Role::whereNotIn('slug', $rolesNotTodisplay)
            ->where('created_by', auth()->user()->id) // Filter by created_by
            ->get();



            return Inertia::render('pages/franchises/create',[ 'serviceLocations'=> $serviceLocations,
            'countries'=> $countries,'roles'=> $roles,'app_for'=>env('APP_FOR'),
        ]);
    }
    public function store(Request $request)
    {
        // dd($request);
        $created_params =   $request->validate([
            // 'name' => 'required',
            'country'=>'required',
            'mobile' => 'required',
            'email' => 'required',
            'role' => 'required',
            'address' => 'required',
            'state' => 'required',
            'city' => 'required',
            'pincode' => 'required',
        ]);
        
        $created_params['first_name'] = $request->input('name');

        $created_params['created_by'] = auth()->user()->id;

        $created_params['active'] = true;

        if ($request->input('service_location_id')) {
            $created_params['service_location_id'] = $request->service_location_id;
            $timezone = ServiceLocation::where('id', $request->input('service_location_id'))->pluck('timezone')->first();
        } else {
            $timezone = config('app.timezone');
        }

        $user_params = ['name'=>$request->input('name'),
            'email'=>$request->input('email'),
            'mobile'=>$request->input('mobile'),
            'city'=>$request->input('city'),
            'timezone'=>$timezone,
            'country'=>$request->input('country'),
            'password' => bcrypt($request->input('password'))
        ];
        $user_params['password'] = bcrypt($request->input('password'));

        $user = $this->user->create($user_params);
      
        if ($uploadedFile = $request->file('profile_picture')) {
            $user['profile_picture'] = $this->imageUploader->file($uploadedFile)
                ->saveProfilePicture();
            $user->save();
        }
        $user->attachRole($request->role);

        $user->franchiseDetail()->create($created_params);

        // dd($created_params);
    
        // Optionally, return a response
        return response()->json([
            'successMessage' => 'Employee created successfully.',
        ], 201);
    }

    public function edit(FranchiseDetail $franchiseDetail)
    {
        // dd($franchiseDetail->user->roles[0]);

        $role = $franchiseDetail->user->roles[0];

        $serviceLocations = ServiceLocation::active()->get();
        $countries = Country::active()->get();

        $rolesNotTodisplay = ['owner','user', 'driver','super-admin','dispatcher'];

        $roles = Role::whereNotIn('slug', $rolesNotTodisplay)
        ->where('created_by', auth()->user()->id)->get();
        
        return Inertia::render('pages/franchises/create',[ 'serviceLocations'=> $serviceLocations,
        'countries'=> $countries,'roles'=> $roles,'franchise'=> $franchiseDetail,'role'=> $role,
        'app_for'=>env('APP_FOR')
        ]);
    }

    public function update(Request $request, FranchiseDetail $franchiseDetail)
    {       

        $updatedParams =  $request->validate([
            'country'=>'required',
            'mobile' => 'required',
            'email' => 'required',
            'role' => 'required',
            'address' => 'required',
            'state' => 'required',
            'city' => 'required',
            'pincode' => 'required',
        ]);

        $updatedParams['first_name'] = $request->input('name');

        $updatedParams['pincode'] = $request->pincode;
       
        if ($request->input('service_location_id')) {
            $created_params['service_location_id'] = $request->service_location_id;
            $timezone = ServiceLocation::where('id', $request->input('service_location_id'))->pluck('timezone')->first();
        } else {
            $timezone = config('app.timezone');
        }
        
        $user_params = ['name'=>$request->input('name'),
            'email'=>$request->input('email'),
            'mobile'=>$request->input('mobile'),
            'city'=>$request->input('city'),
            'timezone'=>$timezone,
            'country'=>$request->input('country'),            
        ];


        if ($uploadedFile = $request->file('profile_picture')) {
            $user_params['profile_picture'] = $this->imageUploader->file($uploadedFile)
                ->saveProfilePicture();
        }

        $franchiseDetail->user->update($user_params);

        $franchiseDetail->user->roles()->detach();

        $franchiseDetail->user->attachRole($request->role);

        $franchiseDetail->update($updatedParams);
      
        // Optionally, return a response
        return response()->json([
            'successMessage' => 'Employee updated successfully.',
        ], 201);
    }

    public function destroy(FranchiseDetail $franchiseDetail)
    {
        $franchiseDetail->user->delete();

        $franchiseDetail->delete();

        return response()->json([
            'successMessage' => 'Employee deleted successfully',
        ]);
    }  

    public function updateStatus(Request $request)
    {
        $status = $request->status; // Toggle the status
    
        $franchise = FranchiseDetail::where('id', $request->id)->first();

        $franchise->user->update(['active' => $status]);

        $franchise->update(['active' => $status]);

        return response()->json([
            'successMessage' => 'Employee Status updated successfully',
        ]);
    }

    public function editPassword(FranchiseDetail $franchiseDetail)
    {
        $role = $franchiseDetail->user->roles[0];

        $serviceLocations = ServiceLocation::active()->get();
        $countries = Country::active()->get();

        $rolesNotTodisplay = ['owner','user', 'driver'];

        $roles = Role::whereNotIn('slug', $rolesNotTodisplay)->get();
            
            return Inertia::render('pages/franchises/edit',[ 'serviceLocations'=> $serviceLocations,
            'countries'=> $countries,'roles'=> $roles,'franchise'=> $franchiseDetail,'role'=> $role,
            'app_for'=>env('APP_FOR')
        ]);
    }

    public function updatePasswords(Request $request, FranchiseDetail $franchiseDetail)
    {
        // Validate the password and confirmation
        $updatedParams = $request->validate([
            'password' => 'required|min:8',  // Confirmed is for password_confirmation
            'confirm_password' => 'required|same:password',
        ]);
        
        $user_params = [
            'password'=>$request->input('password'),
            'confirm_password'=>$request->input('confirm_password'),         
        ];

        if($request->input('password')){
            $validated['password'] = bcrypt($request->input('password'));
        }
        if($request->input('password')){
            $user_params['password'] = $validated['password'];
        }

        $franchiseDetail->user->update($user_params);

        $franchiseDetail->update($updatedParams);
      
        // Optionally, return a response
        return response()->json([
            'successMessage' => 'Employee Password updated successfully.',
        ], 201);
    }
}
