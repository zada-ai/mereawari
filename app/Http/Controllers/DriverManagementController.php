<?php

namespace App\Http\Controllers;
use App\Models\Admin\VehicleType;
use Inertia\Inertia;
use App\Models\Admin\ServiceLocation;
use Illuminate\Http\Request;
use App\Models\Admin\DriverNeededDocument;
use App\Models\Country;
use App\Transformers\CountryTransformer;
use App\Models\Admin\Driver;
use App\Base\Services\ImageUploader\ImageUploaderContract;
use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Admin\Setting;
use App\Models\User;
use App\Base\Libraries\QueryFilter\QueryFilterContract;
use App\Models\Master\Preference;
use App\Base\Filters\Admin\DriverFilter;
use App\Base\Filters\Admin\UserFilter;
use App\Base\Filters\Admin\OwnerFilter;
use Illuminate\Support\Facades\Storage;
use App\Models\Admin\DriverLevelUp;
use App\Models\Admin\DriverDocument;
use App\Models\Payment\DriverWalletHistory;
use App\Base\Constants\Masters\DriverDocumentStatus;
use Carbon\Carbon;
use App\Models\Request\Request as RequestModel;
use App\Base\Filters\Admin\RequestFilter;
use App\Models\Request\RequestBill;
use App\Transformers\User\UserTransformer;
use App\Models\Payment\WalletWithdrawalRequest;
use App\Transformers\Driver\DriverProfileTransformer;
use App\Transformers\Payment\WalletWithdrawalRequestsTransformer;
use App\Jobs\Notifications\SendPushNotification;
use App\Base\Constants\Masters\PushEnums;
use Kreait\Firebase\Contract\Database;
use App\Models\Payment\DriverWallet;
use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Method;
use Illuminate\Support\Facades\Mail;
use App\Mail\DriverApprovedMail;
use App\Mail\DriverDisapproveMail;
use App\Mail\DriverWithdrawalApproveMail;
use App\Mail\DriverWithdrawalDisapproveMail;
use App\Mail\DriverWalletAddAmountMail;
use App\Transformers\Payment\DriverWalletHistoryTransformer;
use App\Jobs\Mails\SendAccountApprovedMailNotification;
use App\Jobs\Mails\SendAccountDisapprovedMailNotification;
use App\Jobs\Mails\SendDriverWalletAmountMailNotification;
use App\Jobs\Mails\SendDriverWithdrawalAcceptMailNotification;
use App\Jobs\Mails\SendDriverWithdrawalDeclineMailNotification;
use App\Models\Admin\ZoneType;
use App\Models\Admin\Owner;
use App\Base\Constants\Auth\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\RequestExport;
use App\Models\Admin\WalletRequest;
use App\Models\Payment\UserWalletHistory;
use App\Models\Payment\OwnerWalletHistory;
use App\Jobs\Mails\SendWalletAmountMailNotification;
use App\Services\OcrSpaceService;
use App\Services\DocumentFieldExtractorService;
use App\Services\FaceMatchService;
use Illuminate\Validation\Rule; // add this at the top with other imports

class DriverManagementController extends BaseController
{

    protected $imageUploader;

    protected $driver;

    protected $user;

    protected $database;


    public function __construct(ImageUploaderContract $imageUploader, Driver $driver, User $user,Database $database)
    {
        $this->imageUploader = $imageUploader;
        $this->driver = $driver;
        $this->database = $database;

    }

    public function approvedDriverIndex()
    {
        $types = VehicleType::active()->get();
        $firebaseKeys = [
            'firebase_api_key', 'firebase_auth_domain', 'firebase_database_url',
            'firebase_project_id', 'firebase_storage_bucket',
            'firebase_messaging_sender_id', 'firebase_app_id'
        ];
        $firebaseSettings = [];
        foreach ($firebaseKeys as $key) {
            $firebaseSettings[$key] = get_firebase_settings($key);
        }
        return Inertia::render('pages/approved_drivers/index', [
            'types'            => $types,
            'app_for'          => env("APP_FOR"),
            'firebaseSettings' => $firebaseSettings,
            'serviceLocations' => ServiceLocation::active()->companyKey()->whereIn('id', get_user_location_ids(auth()->user()))->get(['id','name']),
            'commissionGroups' => \App\Models\Admin\DriverCommissionGroup::orderBy('name')->get(['id', 'name', 'active']),
        ]);
    }

    public function zonesForFilter($serviceLocationId)
    {
        return response()->json([
            'zones' => get_active_zones_for_location($serviceLocationId),
        ]);
    }

    public function list(QueryFilterContract $queryFilter)
    {

        $columns = Schema::getColumnListing('drivers'); // Get all columns
        $filteredColumns = array_diff($columns, ['route_coordinates']); // Exclude route_coordinates

        if (auth()->user()->hasRole('owner')) {
            $ownerId = auth()->user()->owner->id;
            $query = Driver::where('driver_owner_id', $ownerId)
                ->select($filteredColumns)
                ->orderBy('created_at', 'DESC');
        } else {
            $query = Driver::whereNull('owner_id')
                ->select($filteredColumns)
                ->orderBy('created_at', 'DESC');
        }

        $results =  $queryFilter->builder($query)->customFilter(new DriverFilter())->paginate();

        $drivers = $results->items();

        // Manually attach referred_by_name and converted_created_at (accessors bypassed by explicit column select)
        foreach ($drivers as $driver) {
            $driverUser = $driver->user;
            if ($driverUser && $driverUser->referred_by) {
                $refUser = User::find($driverUser->referred_by);
                $driverUser->referred_by_name = $refUser ? $refUser->name : null;
            } elseif ($driverUser) {
                $driverUser->referred_by_name = null;
            }
            $driver->converted_created_at = $driver->converted_created_at;
        }

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }
    public function create()
    {
        // $serviceLocations = ServiceLocation::active()->get();
        $serviceLocations = get_user_locations(auth()->user());
        $vehicleTypes = VehicleType::where('active', true)->get();
        $driver = null;

        $query = Country::active()->get();

        $countries = fractal($query, new CountryTransformer);

        $result = json_decode($countries->toJson(),true);

        $default_country = Country::active()->where('code',get_settings('default_country_code_for_mobile_app'))->first();

        $selected_vehicle_type[] =null;
        // dd($default_country->flag);

        $default_dial_code = $default_country->dial_code;
        $default_country_id = $default_country->id;
        $default_flag = $default_country->flag;

        $preferences = [];
        if(true){
            $preferences = Preference::orderBy('created_at','DESC')->active()->get();
        }

        $owners = Owner::whereIn('owner_type', ['1', 'franchiser'])->get(['id', 'company_name']);

        return Inertia::render('pages/approved_drivers/create', [
            'serviceLocations'=> $serviceLocations,
            'vehicleTypes'=> $vehicleTypes,
            'driver'=> $driver,
            'selected_vehicle_type'=>$selected_vehicle_type,
            'countries'=>$result['data'],
            'default_dial_code'=>$default_dial_code,
            'default_flag'=>$default_flag,
            'default_country_id'=>$default_country_id,
            'preferences' => $preferences,
            'owners' => $owners,
            'commissionGroups' => \App\Models\Admin\DriverCommissionGroup::where('active', true)->orderBy('name')->get(['id', 'name', 'commission_type', 'commission_value']),
        ]);
    }
    public function store(Request $request)
    {
        // Validate the incoming request
        $created_params = $request->validate([
            'name' => 'required',
            'service_location_id' => 'required',
            'vehicle_type' => 'required',
            'car_color' => 'required',
            'car_number' => 'required',
            'transport_type' => 'required',
            'country' => 'required',
            'mobile'=>'required|mobile_number|min:8',
            'email' => 'nullable',
            'gender' => 'required',
            'commission_group_id' => 'nullable|exists:driver_commission_groups,id',
            // 'profile_picture' => 'required'
        ]);
        $created_params['commission_group_id'] = $request->filled('commission_group_id') ? $request->commission_group_id : null;

        $created_params['custom_make'] = $request->vehicle_make;
        $created_params['custom_model'] = $request->vehicle_model;
        $created_params['zone_id'] = $request->input('zone_id') ?: null;

        // Auto-assign logged-in Owner/Franchiser as driver_owner_id, or use selected dropdown value for admin
        if (auth()->user() && auth()->user()->hasRole('owner') && auth()->user()->owner) {
            $created_params['driver_owner_id'] = auth()->user()->owner->id;
        } elseif ($request->filled('driver_owner_id')) {
            $created_params['driver_owner_id'] = $request->input('driver_owner_id');
        }

        // Hash the password
        $created_params['password'] = bcrypt($request->input('password'));

        // New drivers start offline until they toggle online in the Driver app
        $created_params['active'] = false;

        // Handle the profile picture upload
        $profile_picture = null;
        if ($uploadedFile = $request->file('profile_picture')) {
            $profile_picture = $this->imageUploader->file($uploadedFile)
                ->saveProfilePicture();
        }

        // $validate_exists_email = $this->checkEmailExists($request->email)->getData()->exists;
        $validate_exists_email = $this->checkEmailExists($request->email);
        $validate_exists_mobile = $this->checkMobileExists($request->mobile)->getData()->exists;

        $errors = [];
        if ($created_params['email'] && $validate_exists_email) {
            $errors['email'] ='Provided email has already been taken';
        }
        if ($validate_exists_mobile) {
            $errors['mobile'] ='Provided mobile has already been taken';
        }
        if (\App\Support\UniqueIdentityGuard::carNumberExists($request->input('car_number'))) {
            $errors['car_number'] = 'This vehicle number is already registered with another driver.';
        }

        if(count($errors)){
            return response()->json([ 'errors'=>$errors ], 422);
        }

            // Create the User
            $user = User::create([
                'name' => $request->input('name'),
                'email' => $request->input('email'),
                'mobile' => $request->input('mobile'),
                'mobile_confirmed' => true,
                'password' => bcrypt($request->input('password')),
                'refferal_code' => str_random(6),
                'country' => $request->input('country'),
                'profile_picture' => $profile_picture,

            ]);


        // Set the user_id in created_params
        $created_params['user_id'] = $user->id;

        // Create a new Driver (don't manually set the 'id' field)
        $driver = Driver::create($created_params);

        $driver->driverWallet()->create(['amount_added'=>0]);
        $driver->user->rewardPoint()->create(['amount'=>0]);

        foreach (json_decode($request->preference) as $key => $price) {
            $driver->preference()->create([ 'preference_id' => $price['preference_id'],]);
        }

       // Create drivers vehicle data
       if($request->has('vehicle_type'))
       {
               $driver->driverVehicleTypeDetail()->create(['vehicle_type'=>$request->vehicle_type]);
       }
        // Assign the role
        $user->attachRole('driver');

        // Optionally, return a response
        return response()->json([
            'successMessage' => 'Driver created successfully.',
            'driver' => $driver,
        ], 201);
    }

    public function checkMobileExists($mobile, $driverId = null)
    {
        $query = Driver::where('mobile', $mobile);
        if ($driverId !== null) {
            $query->where('id', '!=', $driverId);
        }
        $driverExists = $query->exists();
        return response()->json(['exists' => $driverExists]);
    }

    public function checkEmailExists($email, $userId = null)
    {
        if (empty($email)) {
            return false; // Email is empty, treat as not existing
        }

        $query = User::belongsToRole('driver')->where('email', $email);

        if ($userId !== null) {
            $query->where('id', '!=', $userId);
        }

        return $query->exists();
    }

    public function edit($id)
    {
        // $serviceLocations = ServiceLocation::active()->get();
        $serviceLocations = get_user_locations(auth()->user());
        $vehicleTypes = VehicleType::where('active', true)->get();
        $driver = Driver::find($id);
        $selected_vehicle_type = $driver->driverVehicleTypeDetail()->pluck('vehicle_type');


        $user = $driver->user;


        $query = Country::active()->get();

        $countries = fractal($query, new CountryTransformer);

        $result = json_decode($countries->toJson(),true);

        $default_country = $driver->user->countryDetail()->first();

        // dd($driver->user->profile_picture);

        $default_dial_code = $driver->user->countryDetail->dial_code;
        $default_country_id = $driver->user->countryDetail->id;
        $default_flag = $driver->user->countryDetail->flag;

        $preferences = [];
        $driver->preference =  [];
        if(true){
            $preferences = Preference::orderBy('created_at','DESC')->active()->get();
            $driver->preference =  $driver->preference()->pluck('preference_id');
        }


// dd($driver->getProfilePictureAttribute());
        $owners = Owner::whereIn('owner_type', ['1', 'franchiser'])->get(['id', 'company_name']);

        return Inertia::render(
            'pages/approved_drivers/create', ['countries'=>$result['data'],
            'default_dial_code'=>$default_dial_code,
            'driver'=>$driver,
            'serviceLocations'=> $serviceLocations,
            'vehicleTypes'=> $vehicleTypes,
            'default_flag'=>$default_flag,
            'user'=>$user,
            'preferences' => $preferences,
            'commissionGroups' => \App\Models\Admin\DriverCommissionGroup::where(function ($q) use ($driver) {
                $q->where('active', true)->orWhere('id', $driver->commission_group_id);
            })->orderBy('name')->get(['id', 'name', 'commission_type', 'commission_value']),
            'app_for'=>env("APP_FOR"),
            'selected_vehicle_type'=>$selected_vehicle_type,
            'default_country_id'=>$default_country_id,
            'owners' => $owners]
        );
    }



    public function update(Request $request, Driver $driver)
    {
        // Validate the incoming request
        $updated_params = $request->validate([
            'name' => 'required',
            'service_location_id' => 'required',
            'vehicle_type' => 'required',
            'car_color' => 'required',
            'car_number' => 'required',
            'transport_type' => 'required',
            'country' => 'required',
            'mobile'=>'required|mobile_number|min:8',
            'email' => 'nullable',
            'gender' => 'required',
            'commission_group_id' => 'nullable|exists:driver_commission_groups,id',
        ]);
        $updated_params['commission_group_id'] = ($driver->owner_id === null && $request->filled('commission_group_id'))
            ? $request->commission_group_id : null;

        $updated_params['custom_make'] = $request->vehicle_make;
        $updated_params['custom_model'] = $request->vehicle_model;
        $updated_params['zone_id'] = $request->input('zone_id') ?: null;

        if (\App\Support\UniqueIdentityGuard::carNumberExists($request->input('car_number'), (int) $driver->id)) {
            return response()->json([
                'errors' => ['car_number' => ['This vehicle number is already registered with another driver.']],
            ], 422);
        }

        $user_params = [
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'mobile' => $request->input('mobile'),
            'mobile_confirmed' => true,
            'country' => $request->input('country'),
        ];

        if ($request->filled('password')) {
            $user_params['password'] = bcrypt($request->input('password'));
        }

        if ($uploadedFile = $request->file('profile_picture')) {
            $user_params['profile_picture'] = $this->imageUploader->file($uploadedFile)
                ->saveProfilePicture();
        }

        // $validate_exists_email = $this->checkEmailExists($request->email, $driver->id)->getData()->exists;
        $validate_exists_email = $this->checkEmailExists($request->email, $driver->user_id);
        $validate_exists_mobile = $this->checkMobileExists($request->mobile, $driver->id)->getData()->exists;

        $errors = [];
        if ($user_params['email'] && $validate_exists_email) {
            $errors['email'] ='Provided email has already been taken';
        }
        if ($validate_exists_mobile) {
            $errors['mobile'] ='Provided mobile has already been taken';
        }
        if (\App\Support\UniqueIdentityGuard::carNumberExists($request->input('car_number'))) {
            $errors['car_number'] = 'This vehicle number is already registered with another driver.';
        }

        if(count($errors)){
            return response()->json([ 'errors'=>$errors ], 422);
        }

        // Update user data
        $driver->user->update($user_params);

        // Update driver data
        $driver->update($updated_params);

        // Update driver's vehicle type detail
        if ($request->has('vehicle_type')) {
            $driver->driverVehicleTypeDetail()->update(['vehicle_type' => $request->vehicle_type]);
        }

        $driver->preference()->delete();

        foreach (json_decode($request->preference) as $key => $price) {
            $driver->preference()->create([ 'preference_id' => $price,]);
        }
        // Optionally, return a response
        return response()->json([
            'successMessage' => 'Driver updated successfully.',
            'driver' => $driver,
        ], 201);
    }

    public function editPassword($id)
    {
        // You don't need to fetch other user information here, just the password fields
        $driver = Driver::find($id);
        $user = $driver->user;
        // Return the edit password page
        return Inertia::render(
            'pages/approved_drivers/edit', ['user' => $user, 'driver'=>$driver,]
        );
    }

    public function updatePasswords(Request $request, Driver $driver)
    {
        // Validate the password and confirmation
        $updated_params = $request->validate([
            'password' => 'required|min:8',  // Confirmed is for password_confirmation
            'confirm_password' => 'required|same:password',
        ]);
        $user_params = [
            'password' => $request->input('password'),
            'confirm_password' => $request->input('confirm_password'),
        ];

        if ($request->filled('password')) {
            $user_params['password'] = bcrypt($request->input('password'));
        }

        $driver->user->update($user_params);

        // Update the password
        $driver->update([
            'password' => bcrypt($updated_params['password']),
        ]);
        return response()->json([
            'successMessage' => 'Password updated successfully.',
            'driver' => $driver,
        ], 201);
    }
    public function UpdateDriverDeclineReason(Request $request)
    {
        // dd($request);
        $driver = Driver::whereId($request->id)->first();
        $driver->update([
            'reason' => $request->reason,
            'approve' => 0
        ]);
        //  dd($driver);

        $this->database->getReference('drivers/driver_' . $driver->id)
                ->update(['approve' => 0, 'updated_at' => Database::SERVER_TIMESTAMP]);

                $notification = DB::table('notification_channels')
                ->where('topics', 'Driver Account Disapproval') // Match the correct topic
                ->first();

                // send push notification
                if ($notification && $notification->push_notification == 1) {
                     // Determine the user's language or default to 'en'
                    $userLang = $driver->user->lang ?? 'en';
                    // dd($userLang);

                    // Fetch the translation based on user language or fall back to 'en'
                    $translation = DB::table('notification_channels_translations')
                        ->where('notification_channel_id', $notification->id)
                        ->where('locale', $userLang)
                        ->first();

                    // If no translation exists, fetch the default language (English)
                    if (!$translation) {
                        $translation = DB::table('notification_channels_translations')
                            ->where('notification_channel_id', $notification->id)
                            ->where('locale', 'en')
                            ->first();
                    }


                    $title =  $translation->push_title ?? $notification->push_title;
                    $body = strip_tags($translation->push_body ?? $notification->push_body);
                    dispatch(new SendPushNotification($driver->user, $title, $body));
                }

                // send email account disapproval
                if (!empty($driver->email)) {
                SendAccountDisapprovedMailNotification::dispatch($driver);
                }

        return response()->json([
            'successMessage' => 'Reason declined.',
            'driver' => $driver,
        ], 201);
    }



    public function disapprove(Driver $driver)
    {
        $driver->update(['approve'=>false]);

        return response()->json([
            'successMessage' => 'Driver disapproved successfully',
            'results' => $driver,
        ],201);
    }
    public function destroy(Driver $driver)
    {
        // dd($driver);
        $driver->delete();
        $driver->user->delete();
        $this->database->getReference('drivers/driver_' . $driver->id)
                ->remove();

        return response()->json([
            'successMessage' => 'Driver deleted successfully',
        ]);
    }
    public function approvedDriverViewDocument(Driver $driver)
    {
        // Fetch uploaded documents
        // dd($driver);
        $driverDocuments = $driver->driverDocument ?: collect(); // Default to empty collection if null
        $driverDocuments = $driverDocuments->keyBy('document_id'); // Key by document_id for easy lookup

        // dd($driver->service_location_id);
        // Fetch required documents
        $driverNeededDocuments = DriverNeededDocument::where(function ($query) {
            $query->where('account_type', 'individual')
                  ->orWhere('account_type', 'both');
        })->where('active', true)->where('service_location_id', $driver->service_location_id)
          ->get();

        // Merge data
        $documents = $driverNeededDocuments->map(function ($doc) use ($driverDocuments) {
            $uploadedDoc = $driverDocuments->get($doc->id);
            return [
                'id' => $doc->id,
                'name' => $doc->name,
                'doc_type' => $doc->doc_type,
                'has_identify_number' => $doc->has_identify_number,
                'has_expiry_date' => $doc->has_expiry_date,
                'active' => $doc->active,
                'identify_number_locale_key' => $doc->identify_number_locale_key,
                'account_type' => $doc->account_type,
                'uploaded' => $uploadedDoc ? true : false,
                'expiry_date' => $uploadedDoc->expiry_date ?? null,
                'identify_number' => $uploadedDoc->identify_number ?? null,
                'document_status' => $uploadedDoc->document_status ?? null,
                'comment' => $uploadedDoc->comment ?? null,
                'image' => $uploadedDoc->image ?? null,
                'back_image' => $uploadedDoc->back_image ?? null,
                'document_name_front' => $doc->document_name_front, // Include front name
                'document_name_back' => $doc->document_name_back, // Include back name
            ];
        });

        // dd($documents);

        return Inertia::render('pages/approved_drivers/document', [
            'documents' => $documents,
            'driverId' => $driver->id,
        ]);
    }


    public function driverDocumentList(Driver $driver,QueryFilterContract $queryFilter) {

        static $neededDocsCache = null;

        if (!$neededDocsCache) {
            $neededDocsCache = DriverNeededDocument::where(function ($query) {
                    $query->where('account_type', 'individual')
                        ->orWhere('account_type', 'both');
                })
                ->where('active', true)->where('service_location_id', $driver->service_location_id)
                ->get();
        }

        $driverDocs = $driver->driverDocument
            ? $driver->driverDocument->keyBy('document_id')
            : collect();

        $documents = $neededDocsCache->map(function ($doc) use ($driverDocs) {
            $uploaded = $driverDocs->get($doc->id);

            return [
                'id' => $doc->id,
                'name' => $doc->name,
                'doc_type' => $doc->doc_type,
                'has_identify_number' => $doc->has_identify_number,
                'has_expiry_date' => $doc->has_expiry_date,
                'active' => $doc->active,
                'identify_number_locale_key' => $doc->identify_number_locale_key,
                'account_type' => $doc->account_type,
                'uploaded' => (bool) $uploaded,
                'expiry_date' => $uploaded->expiry_date ?? null,
                'identify_number' => $uploaded->identify_number ?? null,
                'document_status' => $uploaded->document_status ?? null,
                'comment' => $uploaded->comment ?? null,
                'image' => $uploaded->image ?? null,
                'back_image' => $uploaded->back_image ?? null,
                'document_name_front' => $doc->document_name_front,
                'document_name_back' => $doc->document_name_back,
            ];
        });

        return response()->json([
            'results' => $documents->values(),
        ]);
    }


    public function documentUpload(DriverNeededDocument $document, Driver $driverId)
    {
        $driverId = $driverId->load('serviceLocation');
        $uploaded = $driverId->driverDocument()->where('document_id', $document->id)->first();

        return Inertia::render('pages/approved_drivers/document_upload',['driverId'=>$driverId,
        'uploaded'=>$uploaded, 'document'=>$document,]);

    }

    public function documentUploadStore(Request $request, DriverNeededDocument $document, Driver $driverId, OcrSpaceService $ocr, DocumentFieldExtractorService $extractor,FaceMatchService $faceMatch)
    {
        $enable_user_auto_approval_document = get_settings('auto_approve_document');
        $created_params = $request->only(['identify_number']);

        $created_params['driver_id'] = $driverId->id;
        $created_params['document_id'] = $document->id;

        $created_params['expiry_date'] = null;

        $created_params['document_status'] = DriverDocumentStatus::UPLOADED_AND_WAITING_FOR_APPROVAL;

        // Check if document exists
        $driver_documents = DriverDocument::where('driver_id', $driverId->id)->where('document_id', $document->id)->first();
        if ($driver_documents) {
            $created_params['document_status'] = DriverDocumentStatus::REUPLOADED_AND_WAITING_FOR_APPROVAL;
        }

        // ✅ Validate identify_number: required + unique (only when this document type requires it)
        if ($document->has_identify_number) {
            $request->validate(
                [
                    'identify_number' => [
                        'required',
                        Rule::unique('driver_documents', 'identify_number')
                            ->ignore($driver_documents->id ?? null),
                    ],
                ],
                [
                    'identify_number.required' => 'The identify number is required.',
                    'identify_number.unique' => 'This identify number is already used by another document.',
                ]
            );
            if (\App\Support\UniqueIdentityGuard::identifyNumberExists('driver_documents', $request->input('identify_number'), $driver_documents->id ?? null)) {
                return response()->json([
                    'errors' => ['identify_number' => ['This CNIC / Vehicle Registration number is already registered with another driver.']],
                ], 422);
            }
        }

        if ($request->expiry_date != null) {
            $expiry_date = Carbon::parse($request->expiry_date)->toDateTimeString();
            $created_params['expiry_date'] = $expiry_date;
        }

        if ($uploadedFile = $request->file('image')) {
            $created_params['image'] = $this->imageUploader->file($uploadedFile)
                ->saveDriverDocument($driverId->id);
        }

        if ($uploadedFile = $request->file('back_image')) {
            $created_params['back_image'] = $this->imageUploader->file($uploadedFile)
                ->saveDriverDocument($driverId->id);
        }

        if ($enable_user_auto_approval_document == "1") {
            $verify_document = $this->documentAutoApprove($request, $document, $driverId, $ocr, $extractor,$faceMatch);
            if ($verify_document == 1) {
                $created_params['document_status'] = 1;
            }
        }

        if ($driver_documents) {
            DriverDocument::where('driver_id', $driverId->id)->where('document_id', $document->id)->update($created_params);
        } else {
            DriverDocument::create($created_params);
        }

        return response()->json([
            'successMessage' => 'Driver Document uploaded successfully.',
            'driverId' => $driverId,
            'document' => $document
        ], 201);
    }

    public function documentAutoApprove($request, $document, $driver, $ocr, $extractor, $faceMatch)
    {
        $isAutoApprove = 0;

        if (in_array($document->name, ['Driver CNIC'])) {
            $isAutoApprove = $this->cnicAutoApprove($request, $document, $driver, $ocr, $extractor);
        }

        if (in_array($document->name, ['Driving License'])) {
            $isAutoApprove = $this->licenseAutoApprove($request, $document, $driver, $ocr, $extractor);
        }

        if (in_array($document->name, ['Vehicle Number Plate Picture'])) {
            $isAutoApprove = $this->vehiclePlateAutoApprove($request, $document, $driver, $ocr, $extractor);
        }

        if (in_array($document->name, ['Vehicle Registration Book/Card'])) {
            $isAutoApprove = $this->vehicleRegistrationAutoApprove($request, $document, $driver, $ocr, $extractor);
        }

        if (in_array($document->name, ['Police Clearance Certificate'])) {
            $isAutoApprove = $this->policeClearanceAutoApprove($request, $document, $driver, $ocr, $extractor);
        }

        if (in_array($document->name, ['Vehicle Fitness Certificate'])) {
            $isAutoApprove = $this->vehicleFitnessAutoApprove($request, $document, $driver, $ocr, $extractor);
        }

        if (in_array($document->name, ['Driver Live Selfie / Face Verification'])) {
            $isAutoApprove = $this->selfiAutoApprove($request, $document, $driver, $faceMatch);
        }

        if (in_array($document->name, ['Driver photo with vehicle front number plate and holding CNIC'])) {
            $isAutoApprove = $this->driverVehiclePhoto($request, $document, $driver, $ocr, $extractor, $faceMatch);
        }

        return $isAutoApprove;
    }

    public function driverVehiclePhoto($request, $document, $driver, $ocr, $extractor, $faceMatch)
    {
        $driverCnic = DriverDocument::where('driver_id', $driver->id)->where('document_status', 1)->whereHas('driverNeededDocuments', function($n){
            $n->where('name', 'Driver CNIC');
        })->first();

        // dd($driverCnic);

        $driverVehiclePlate = DriverDocument::where('driver_id', $driver->id)->where('document_status', 1)->whereHas('driverNeededDocuments', function($n){
            $n->where('name', 'Vehicle Number Plate Picture');
        })->first();

        // dd($driverVehiclePlate);

        if(!$driverCnic || !$driverCnic->image || !$driverVehiclePlate || !$driverVehiclePlate->image){
            return 0;
        }

        $isAutoApprove = 0;
        $driver_documents = DriverDocument::where('driver_id', $driver->id)->where('document_id', $document->id)->first();

        if ($request->hasFile('image')) {
            $frontPath = $request->file('image')->store('api_documents', 'public');
            $frontAbsolutePath = Storage::disk('public')->path($frontPath);
        } else {
            if ($driver_documents && $driver_documents->image) {
                $frontPath = parse_url($driver_documents->image, PHP_URL_PATH);
                $frontAbsolutePath = Storage::disk('public')->path($frontPath);
            } else {
                return 0;
            }
        }

        $cnicPath = parse_url($driverCnic->image, PHP_URL_PATH);
        $cnicAbsolutePath = Storage::disk('public')->path($cnicPath);

        $result = $faceMatch->compare($cnicAbsolutePath, $frontAbsolutePath);

        // dd($result);

        $frontOcrText = $ocr->extractText($frontAbsolutePath);

        if ($frontOcrText === null || $frontOcrText === '') {
            return 0;
        }

        $frontOcrTextArray = explode("\n", $frontOcrText);

        // dd($frontOcrTextArray);
        $confidence = $result['confidence'] ?? null;
        if (isset($result['error_message'])) {
            return 0;
        } elseif ($confidence !== null) {

            if($confidence >= 70 && str_contains($frontOcrText, $driverVehiclePlate->identify_number) && str_contains($frontOcrText, $driverCnic->identify_number)){
                return 1;
            }
        }

        return $isAutoApprove;

    }
    public function selfiAutoApprove($request, $document, $driver,  $faceMatch)
    {
        $driverCnic = DriverDocument::where('driver_id', $driver->id)->where('document_status', 1)->whereHas('driverNeededDocuments', function($n){
            $n->where('name', 'Driver CNIC');
        })->first();

        if(!$driverCnic || !$driverCnic->image){
            return 0;
        }

        $isAutoApprove = 0;
        $driver_documents = DriverDocument::where('driver_id', $driver->id)->where('document_id', $document->id)->first();

        if ($request->hasFile('image')) {
            $frontPath = $request->file('image')->store('api_documents', 'public');
            $frontAbsolutePath = Storage::disk('public')->path($frontPath);
        } else {
            if ($driver_documents && $driver_documents->image) {
                $frontPath = parse_url($driver_documents->image, PHP_URL_PATH);
                $frontAbsolutePath = Storage::disk('public')->path($frontPath);
            } else {
                return 0;
            }
        }

        $cnicPath = parse_url($driverCnic->image, PHP_URL_PATH);
        $cnicAbsolutePath = Storage::disk('public')->path($cnicPath);

        $result = $faceMatch->compare($cnicAbsolutePath, $frontAbsolutePath);
        $confidence = $result['confidence'] ?? null;
        if (isset($result['error_message'])) {
            return 0;
        } elseif ($confidence !== null) {
            if($confidence >= 75){
                return 1;
            }
        }

        return $isAutoApprove;
    }

    public function vehicleFitnessAutoApprove($request, $document, $driver, $ocr, $extractor)
    {
        $isAutoApprove = 0;
        $driver_documents = DriverDocument::where('driver_id', $driver->id)->where('document_id', $document->id)->first();

        $today = now()->format('Y-m-d');

        if ($request->hasFile('image')) {
            $frontPath = $request->file('image')->store('api_documents', 'public');
            $frontAbsolutePath = Storage::disk('public')->path($frontPath);
        } else {
            if ($driver_documents && $driver_documents->image) {
                $frontPath = parse_url($driver_documents->image, PHP_URL_PATH);
                $frontAbsolutePath = Storage::disk('public')->path($frontPath);
            } else {
                return 0;
            }
        }

        $frontOcrText = $ocr->extractText($frontAbsolutePath);

        // dd($frontOcrText);
        if ($frontOcrText === null || $frontOcrText === '') {
            return 0;
        }

        $frontFields = $extractor->extract($frontOcrText, $document->name);


        if(($frontFields['identify_number'] == $request->identify_number) && ($frontFields['expiry_date'] == $request->expiry_date)  && $frontFields['expiry_date'] > $today)
        {
            $isAutoApprove = 1;
        }

        return $isAutoApprove;
    }

    public function policeClearanceAutoApprove($request, $document, $driver, $ocr, $extractor)
    {
        $isAutoApprove = 0;
        $driver_documents = DriverDocument::where('driver_id', $driver->id)->where('document_id', $document->id)->first();

        if ($request->hasFile('image')) {
            $frontPath = $request->file('image')->store('api_documents', 'public');
            $frontAbsolutePath = Storage::disk('public')->path($frontPath);
        } else {
            if ($driver_documents && $driver_documents->image) {
                $frontPath = parse_url($driver_documents->image, PHP_URL_PATH);
                $frontAbsolutePath = Storage::disk('public')->path($frontPath);
            } else {
                return 0;
            }
        }

        $frontOcrText = $ocr->extractText($frontAbsolutePath);

        // dd($frontOcrText);
        if ($frontOcrText === null || $frontOcrText === '') {
            return 0;
        }

        $frontFields = $extractor->extract($frontOcrText, $document->name);


        if($frontFields['identify_number'] == $request->identify_number)
        {
            $isAutoApprove = 1;
        }

        return $isAutoApprove;
    }

    public function vehicleRegistrationAutoApprove($request, $document, $driver, $ocr, $extractor)
    {
        $isAutoApprove = 0;
        $today = now()->format('Y-m-d');
        $driver_documents = DriverDocument::where('driver_id', $driver->id)->where('document_id', $document->id)->first();

        if ($request->hasFile('image')) {
            $frontPath = $request->file('image')->store('api_documents', 'public');
            $frontAbsolutePath = Storage::disk('public')->path($frontPath);
        } else {
            if ($driver_documents && $driver_documents->image) {
                $frontPath = parse_url($driver_documents->image, PHP_URL_PATH);
                $frontAbsolutePath = Storage::disk('public')->path($frontPath);
            } else {
                return 0;
            }
        }

        $frontOcrText = $ocr->extractText($frontAbsolutePath);

        // dd($frontOcrText);
        if ($frontOcrText === null || $frontOcrText === '') {
            return 0;
        }

        $frontFields = $extractor->extract($frontOcrText, $document->name);


        // dd($frontFields);
        $frontOcrTextArray = explode("\n", $frontOcrText);

        // for back
        // if ($request->hasFile('back_image')) {
        //     $backPath = $request->file('back_image')->store('api_documents', 'public');
        //     $backAbsolutePath = Storage::disk('public')->path($backPath);
        // } else {
        //     if ($driver_documents && $driver_documents->back_image) {
        //         $backPath = parse_url($driver_documents->back_image, PHP_URL_PATH);
        //         $backAbsolutePath = Storage::disk('public')->path($backPath);
        //     } else {
        //         return 0;
        //     }
        // }

        // $backOcrText = $ocr->extractText($backAbsolutePath);

        // if ($backOcrText === null || $backOcrText === '') {
        //     return 0;
        // }

        // $backFields = $extractor->extract($backOcrText);
        //

        // $backOcrTextArray = explode("\n", $backOcrText);
        // dd($backFields);

        if ($frontFields['identify_number'] == $request->identify_number) {
            $isAutoApprove = 1;
        }

        return $isAutoApprove;
    }
    public function vehiclePlateAutoApprove($request, $document, $driver, $ocr, $extractor){
        $isAutoApprove = 0;

        $driver_documents = DriverDocument::where('driver_id', $driver->id)->where('document_id', $document->id)->first();

        if ($request->hasFile('image')) {
            $frontPath = $request->file('image')->store('api_documents', 'public');
            $frontAbsolutePath = Storage::disk('public')->path($frontPath);
        } else {
            if ($driver_documents && $driver_documents->image) {
                $frontPath = parse_url($driver_documents->image, PHP_URL_PATH);
                $frontAbsolutePath = Storage::disk('public')->path($frontPath);
            } else {
                return 0;
            }
        }

        $frontOcrText = $ocr->extractText($frontAbsolutePath);

        // dd($frontOcrText);
        if ($frontOcrText === null || $frontOcrText === '') {
            return 0;
        }

        $frontFields = $extractor->extract($frontOcrText, $document->name);


        // dd($frontFields);
        $frontOcrTextArray = explode("\n", $frontOcrText);

        // for back
        if ($request->hasFile('back_image')) {
            $backPath = $request->file('back_image')->store('api_documents', 'public');
            $backAbsolutePath = Storage::disk('public')->path($backPath);
        } else {
            if ($driver_documents && $driver_documents->back_image) {
                $backPath = parse_url($driver_documents->back_image, PHP_URL_PATH);
                $backAbsolutePath = Storage::disk('public')->path($backPath);
            } else {
                return 0;
            }
        }

        $backOcrText = $ocr->extractText($backAbsolutePath);

        if ($backOcrText === null || $backOcrText === '') {
            return 0;
        }

        $backFields = $extractor->extract($backOcrText, $document->name);


        $backOcrTextArray = explode("\n", $backOcrText);
        // dd($backFields);
        $identify_number = $request->identify_number;
        // dd($frontOcrTextArray);

        if(in_array($identify_number, $frontOcrTextArray) && in_array($identify_number, $backOcrTextArray))
        {
            $isAutoApprove = 1;
        }

        return $isAutoApprove;
    }

    public function licenseAutoApprove($request, $document, $driver, $ocr, $extractor){
        $isAutoApprove = 0;
        $today = now()->format('Y-m-d');
        $driver_documents = DriverDocument::where('driver_id', $driver->id)->where('document_id', $document->id)->first();

        if ($request->hasFile('image')) {
            $frontPath = $request->file('image')->store('api_documents', 'public');
            $frontAbsolutePath = Storage::disk('public')->path($frontPath);
        } else {
            if ($driver_documents && $driver_documents->image) {
                $frontPath = parse_url($driver_documents->image, PHP_URL_PATH);
                $frontAbsolutePath = Storage::disk('public')->path($frontPath);
            } else {
                return 0;
            }
        }

        $frontOcrText = $ocr->extractText($frontAbsolutePath);

        // dd($frontOcrText);
        if ($frontOcrText === null || $frontOcrText === '') {
            return 0;
        }

        $frontFields = $extractor->extract($frontOcrText, $document->name);


        // dd($frontFields);
        $frontOcrTextArray = explode("\n", strtolower($frontOcrText));

        // for back
        // if ($request->hasFile('back_image')) {
        //     $backPath = $request->file('back_image')->store('api_documents', 'public');
        //     $backAbsolutePath = Storage::disk('public')->path($backPath);
        // } else {
        //     if ($driver_documents && $driver_documents->back_image) {
        //         $backPath = parse_url($driver_documents->back_image, PHP_URL_PATH);
        //         $backAbsolutePath = Storage::disk('public')->path($backPath);
        //     } else {
        //         return 0;
        //     }
        // }

        // $backOcrText = $ocr->extractText($backAbsolutePath);

        // if ($backOcrText === null || $backOcrText === '') {
        //     return 0;
        // }

        // $backFields = $extractor->extract($backOcrText, $document->name);
        //

        // $backOcrTextArray = explode("\n", $backOcrText);
        // dd($backFields);

        if (($frontFields['identify_number'] ==  $request->identify_number) && (in_array(strtolower($driver->name),$frontOcrTextArray) || strtolower($frontFields['name']) ==  strtolower($driver->name)) && ($frontFields['expiry_date'] == $request->expiry_date) && $frontFields['expiry_date'] > $today) {
            $isAutoApprove = 1;
        }

        return $isAutoApprove;
    }

    public function cnicAutoApprove($request, $document, $driver, $ocr, $extractor)
    {
        $isAutoApprove = 0;
        $today = now()->format('Y-m-d');
        $driver_documents = DriverDocument::where('driver_id', $driver->id)->where('document_id', $document->id)->first();

        if ($request->hasFile('image')) {
            $frontPath = $request->file('image')->store('api_documents', 'public');
            $frontAbsolutePath = Storage::disk('public')->path($frontPath);
        } else {
            if ($driver_documents && $driver_documents->image) {
                $frontPath = parse_url($driver_documents->image, PHP_URL_PATH);
                $frontAbsolutePath = Storage::disk('public')->path($frontPath);
            } else {
                return 0;
            }
        }

        $frontOcrText = $ocr->extractText($frontAbsolutePath);

        // dd($frontOcrText);
        if ($frontOcrText === null || $frontOcrText === '') {
            return 0;
        }

        $frontFields = $extractor->extract($frontOcrText, $document->name);


        // dd($frontFields);
        $frontOcrTextArray = explode("\n", $frontOcrText);

        // for back
        if ($request->hasFile('back_image')) {
            $backPath = $request->file('back_image')->store('api_documents', 'public');
            $backAbsolutePath = Storage::disk('public')->path($backPath);
        } else {
            if ($driver_documents && $driver_documents->back_image) {
                $backPath = parse_url($driver_documents->back_image, PHP_URL_PATH);
                $backAbsolutePath = Storage::disk('public')->path($backPath);
            } else {
                return 0;
            }
        }

        $backOcrText = $ocr->extractText($backAbsolutePath);

        if ($backOcrText === null || $backOcrText === '') {
            return 0;
        }

        $backFields = $extractor->extract($backOcrText, $document->name);


        $backOcrTextArray = explode("\n", $backOcrText);
        // dd($backFields);

        if ( $frontFields['identify_number'] == $backFields['identify_number'] && strtolower($driver->name) == strtolower($frontFields['name']) && $frontFields['identify_number'] == $request->identify_number && $frontFields['expiry_date'] == $request->expiry_date && $frontFields['expiry_date'] > $today) {
            $isAutoApprove = 1;
        }

        return $isAutoApprove;
    }

    public function approveDocumentStatus($driver)
    {
        $driver = Driver::with('driverDocument')->find($driver);
        $is_fleet = $driver->owner_id ? true : false;

        $needed_query = DriverNeededDocument::active();
        if ($is_fleet) {
            $needed_query->where(function($query) {
                $query->where('account_type', 'fleet_driver')->orWhere('account_type', 'both');
            });
        } else {
            $needed_query->where(function($query) {
                $query->where('account_type', 'individual')->orWhere('account_type', 'both');
            });
        }
        $neededDoc = $needed_query->where('service_location_id', $driver->service_location_id)->count();

        $uploadedDoc = $driver->driverDocument()
            ->whereHas('driverNeededDocuments', function ($query) use ($is_fleet, $driver) {
                $query->where('active', true)->where('service_location_id', $driver->service_location_id);
                if ($is_fleet) {
                    $query->where(function ($query) {
                        $query->where('account_type', 'fleet_driver')
                            ->orWhere('account_type', 'both');
                    });
                } else {
                    $query->where(function ($query) {
                        $query->where('account_type', 'individual')
                            ->orWhere('account_type', 'both');
                    });
                }
            })
            ->whereIn('document_status', [1])
            ->count();

            if($neededDoc != $uploadedDoc || $neededDoc == 0){
                return response()->json([
                    'status' => 'failure',
                    'message' => 'Driver document Disapproved.',
                    'data' =>'uploaddocument'
                ]);
            }



            $wasApproved = (bool) $driver->approve;
            $driver->update([
                'approve'=>1,
                'reason' =>Null
            ]);

            $this->database->getReference('drivers/driver_' . $driver->id)
            ->update(['approve' => 1, 'updated_at' => Database::SERVER_TIMESTAMP]);

            if (!$wasApproved) {
            $notification = DB::table('notification_channels')
            ->where('topics', 'Driver Account Approval') // Match the correct topic
            ->first();

            // send push notification
            if ($notification && $notification->push_notification == 1) {
                $userLang = $driver->user->lang ?? 'en';
                $translation = DB::table('notification_channels_translations')
                    ->where('notification_channel_id', $notification->id)
                    ->where('locale', $userLang)
                    ->first();
                if (!$translation) {
                    $translation = DB::table('notification_channels_translations')
                        ->where('notification_channel_id', $notification->id)
                        ->where('locale', 'en')
                        ->first();
                }

                $title =  $translation->push_title ?? $notification->push_title;
                $body = strip_tags($translation->push_body ?? $notification->push_body);
                dispatch(new SendPushNotification($driver->user, $title, $body));
            }

            // send email account approved
            if (!empty($driver->email)) {
                SendAccountApprovedMailNotification::dispatch($driver);
            }
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Driver document Approved.',
            ]);



    }
    public function approveDriverDocument($documentId, $driverId, $status, Request $request)
    {
        $driverDoc = DriverDocument::where('driver_id', $driverId)->where('document_id', $documentId)->first();

        if (!$driverDoc) {
            return response()->json([
                'status' => 'failure',
                'message' => 'Document not found for the given driver.'
            ], 404); // Return a 404 status code for better semantics
        }

        $driverDoc->update(['document_status' => $status,"comment" => $request->reason]);

        $driver = Driver::find($driverId);
        $documentStatuses = $driver->driverDocument->pluck('document_status');

        $is_fleet = $driver->owner_id ? true : false;

        $needed_query = DriverNeededDocument::active()->where('is_required', true);
        if ($is_fleet) {
            $needed_query->where(function($query) {
                $query->where('account_type','fleet_driver')->orWhere('account_type','both');
            });
        } else {
            $needed_query->where(function($query) {
                $query->where('account_type','individual')->orWhere('account_type','both');
            });
        }
        $neededDoc = $needed_query->where('service_location_id', $driver->service_location_id)->count();

        $uploadedDoc = $driver->driverDocument()->whereHas('driverNeededDocuments',function($query) use ($is_fleet, $driver) {
            $query->where('active',true)->where('is_required', true)->where('service_location_id', $driver->service_location_id);
            if ($is_fleet) {
                $query->where(function($query) {
                    $query->where('account_type','fleet_driver')->orWhere('account_type','both');
                });
            } else {
                $query->where(function($query) {
                    $query->where('account_type','individual')->orWhere('account_type','both');
                });
            }
        })->count();

        if ($neededDoc == 0 || $neededDoc != $uploadedDoc) {
            return response()->json([
                'status' => 'success',
                'message' => 'Document status updated.',
                'allDocumentsApproved' => false,
            ]);
        }

        if($status==1)
        {

            // Get all document IDs that match the condition
            $docIds = $driver->driverDocument()
            ->whereHas('driverNeededDocuments', function ($query) use ($is_fleet, $driver) {
                $query->where('active', true)->where('is_required', true)->where('service_location_id', $driver->service_location_id);
                if ($is_fleet) {
                    $query->where(function($query) {
                        $query->where('account_type','fleet_driver')->orWhere('account_type','both');
                    });
                } else {
                    $query->where(function($query) {
                        $query->where('account_type','individual')->orWhere('account_type','both');
                    });
                }
            })->pluck("id");

            // Get statuses of the driver's documents
            $documentStatus = $driver->driverDocument->whereIn('id', $docIds)->pluck('document_status');

            $allDocumentsApproved = $documentStatus->every(function ($value) {
                return $value == 1;
            });
            if ($allDocumentsApproved)
            {
                $wasApproved = (bool) $driver->approve;
                $driver->update([
                    'approve'=>1,
                    'reason' => null
                ]);

                $this->database->getReference('drivers/driver_' . $driver->id)
                ->update(['approve' => 1, 'updated_at' => Database::SERVER_TIMESTAMP]);

                if (!$wasApproved) {
                    $notification = DB::table('notification_channels')
                    ->where('topics', 'Driver Account Approval') // Match the correct topic
                    ->first();

                    // send push notification
                    if ($notification && $notification->push_notification == 1) {
                        $userLang = $driver->user->lang ?? 'en';
                        $translation = DB::table('notification_channels_translations')
                            ->where('notification_channel_id', $notification->id)
                            ->where('locale', $userLang)
                            ->first();
                        if (!$translation) {
                            $translation = DB::table('notification_channels_translations')
                                ->where('notification_channel_id', $notification->id)
                                ->where('locale', 'en')
                                ->first();
                        }

                        $title =  $translation->push_title ?? $notification->push_title;
                        $body = strip_tags($translation->push_body ?? $notification->push_body);
                        dispatch(new SendPushNotification($driver->user, $title, $body));
                    }

                    // send email account approved
                    if (!empty($driver->email)) {
                        SendAccountApprovedMailNotification::dispatch($driver);
                    }
                }

                return response()->json([
                    'status' => 'success',
                    'message' => 'Driver approved successfully.',
                    'allDocumentsApproved'=>$allDocumentsApproved,
                ]);
           }

        }else{

            $allDocumentsDisapproved = $documentStatuses->contains(5);

            if ($allDocumentsDisapproved)
            {
                // $driver = Driver::whereId($request->id)->first();
                $driver->update([
                    'approve'=>0,
                    'reason'=> $request->reason,
                ]);

                $this->database->getReference('drivers/driver_' . $driver->id)
                ->update(['reason'=> $request->reason,'approve' => 0, 'updated_at' => Database::SERVER_TIMESTAMP]);

                // $title = custom_trans('driver_declined_title', [], $driver->user->lang);
                // $body = custom_trans('driver_declined_body', [], $driver->user->lang);


                $notification = DB::table('notification_channels')
                ->where('topics', 'Driver Account Disapproval') // Match the correct topic
                ->first();

                // send push notification
                if ($notification && $notification->push_notification == 1) {
                     // Determine the user's language or default to 'en'
                    $userLang = $driver->user->lang ?? 'en';
                    // dd($userLang);

                    // Fetch the translation based on user language or fall back to 'en'
                    $translation = DB::table('notification_channels_translations')
                        ->where('notification_channel_id', $notification->id)
                        ->where('locale', $userLang)
                        ->first();

                    // If no translation exists, fetch the default language (English)
                    if (!$translation) {
                        $translation = DB::table('notification_channels_translations')
                            ->where('notification_channel_id', $notification->id)
                            ->where('locale', 'en')
                            ->first();
                    }


                    $title =  $translation->push_title ?? $notification->push_title;
                    $body = strip_tags($translation->push_body ?? $notification->push_body);
                    dispatch(new SendPushNotification($driver->user, $title, $body));
                }

                // send email account disapproval
                if (!empty($driver->email)) {
                SendAccountDisapprovedMailNotification::dispatch($driver);
                }

                // dispatch(new SendPushNotification($driver->user, $title, $body));
                // return redirect()->route('approveddriver.Index');
                return response()->json([
                    'status' => 'success',
                    'message' => 'Driver document Disapproved.',
                    'allDocumentsDisapproved'=>$allDocumentsDisapproved
                ]);
           }
        }



        // return response()->json([
        //     'status' => 'success',
        //     'message' => 'Driver document approved successfully.',
        // ]);
    }


    public function viewProfile(Driver $driver)
    {
        // dd($driver);

        // ✅ Preload only necessary relationships to reduce N+1 queries
        $driver->load([
            'user.countryDetail:id,currency_symbol',
            'driverWallet',
        ]);

        // ✅ Firebase settings — use a single helper call to reduce DB lookups
        $firebaseKeys = [
            'firebase_api_key', 'firebase_auth_domain', 'firebase_database_url',
            'firebase_project_id', 'firebase_storage_bucket',
            'firebase_messaging_sender_id', 'firebase_app_id'
        ];
        $firebaseSettings = [];
        foreach ($firebaseKeys as $key) {
            $firebaseSettings[$key] = get_firebase_settings($key);
        }

        $currency = $driver->user->countryDetail->currency_symbol ?? '';
        $driver_date = $driver->getConvertedCreatedAtAttribute();
        $driver_wallet = $driver->driverWallet;

        // ✅ Precount instead of fetching all request details
        $accepted_count = $driver->requestDetail()->count();
        $completed_ride_count = $driver->requestDetail()->where('is_completed', 1)->count();
        $canceled_ride_count = $driver->requestDetail()->where('is_cancelled', 1)->count();
        $rejected_count = $driver->rejectedRequestDetail()->count();
        $total_rides = $accepted_count + $rejected_count;

        $acceptance_rate = $total_rides > 0 ? round(($accepted_count / $total_rides) * 100, 2) : 0;
        $cancellation_rate = $total_rides > 0 ? round(($rejected_count / $total_rides) * 100, 2) : 0;

        // ✅ Aggregate trip data in one SQL call (no loops)
        $today = Carbon::today()->toDateString();
        $trip_data = RequestModel::companyKey()
            ->selectRaw("
                SUM(is_completed = 1) AS completed,
                SUM(is_cancelled = 1) AS cancelled,
                SUM(is_completed = 1 AND DATE(created_at) = ?) AS completed_today,
                SUM(is_cancelled = 1 AND DATE(created_at) = ?) AS cancelled_today
            ", [$today, $today])
            ->where('driver_id', $driver->id)
            ->first();

        // ✅ Earnings aggregation — one query, no loops
        $earnings_data = RequestModel::leftJoin('request_bills', 'requests.id', '=', 'request_bills.request_id')
            ->selectRaw("
                IFNULL(SUM(IF(requests.payment_opt=0 AND DATE(requests.created_at)=?, request_bills.total_amount, 0)), 0) AS today_card,
                IFNULL(SUM(IF(requests.payment_opt=1 AND DATE(requests.created_at)=?, request_bills.total_amount, 0)), 0) AS today_cash,
                IFNULL(SUM(IF(requests.payment_opt=2 AND DATE(requests.created_at)=?, request_bills.total_amount, 0)), 0) AS today_wallet,
                IFNULL(SUM(IF(DATE(requests.created_at)=?, request_bills.total_amount, 0)), 0) AS today_total,

                IFNULL(SUM(IF(requests.payment_opt=0, request_bills.total_amount, 0)), 0) AS overall_card,
                IFNULL(SUM(IF(requests.payment_opt=1, request_bills.total_amount, 0)), 0) AS overall_cash,
                IFNULL(SUM(IF(requests.payment_opt=2, request_bills.total_amount, 0)), 0) AS overall_wallet,
                IFNULL(SUM(request_bills.total_amount), 0) AS overall_total,

                IFNULL(SUM(request_bills.admin_commision_with_tax), 0) AS admin_commission,
                IFNULL(SUM(request_bills.driver_commision), 0) AS driver_commission
            ", [$today, $today, $today, $today])
            ->companyKey()
            ->where('requests.is_completed', true)
            ->where('driver_id', $driver->id)
            ->first();

        // ✅ Round values in one pass
        $earnings_data = collect($earnings_data)->map(fn($v) => round((float)$v, 2))->toArray();

        // ✅ Generate monthly chart data efficiently
        $startDate = Carbon::now()->startOfYear();
        $endDate = Carbon::now();
        $months = [];
        $earningsChartData = ['months' => [], 'values' => []];
        $tripsChartData = ['months' => [], 'completed' => [], 'cancelled' => []];

        while ($startDate->lte($endDate)) {
            $from = $startDate->copy()->startOfMonth();
            $to = $startDate->copy()->endOfMonth();
            $monthName = $startDate->monthName;
            $shortName = $startDate->shortEnglishMonth;

            $months[] = $shortName;
            $earningsChartData['months'][] = $monthName;

            // ✅ Aggregated sums instead of multiple per-row queries
            $monthlyEarnings = RequestBill::whereHas('requestDetail', function ($q) use ($from, $to, $driver) {
                    $q->where('driver_id', $driver->id)
                    ->whereBetween('trip_start_time', [$from, $to])
                    ->whereIsCompleted(true);
                })
                ->sum('total_amount');

            $completedTrips = RequestModel::whereBetween('trip_start_time', [$from, $to])
                ->where('driver_id', $driver->id)
                ->whereIsCompleted(true)
                ->count();

            $cancelledTrips = RequestModel::whereBetween('trip_start_time', [$from, $to])
                ->where('driver_id', $driver->id)
                ->whereIsCancelled(true)
                ->count();

            $earningsChartData['values'][] = round($monthlyEarnings, 2);
            $tripsChartData['months'][] = $shortName;
            $tripsChartData['completed'][] = $completedTrips;
            $tripsChartData['cancelled'][] = $cancelledTrips;

            $startDate->addMonth();
        }

        $data = [
            'driver' => $driver,
            'driver_date' => $driver_date,
            'currency' => $currency,
            'app_for' => env('APP_FOR'),
            'completed_ride_count' => $completed_ride_count,
            'canceled_ride_count' => $canceled_ride_count,
            'default_lat' => get_settings('default_latitude'),
            'default_lng' => get_settings('default_longitude'),
            'trip_data' => $trip_data,
            'earnings_data' => $earnings_data,
            'acceptance_rate' => $acceptance_rate,
            'cancellation_rate' => $cancellation_rate,
            'earningsChartData' => $earningsChartData,
            'tripsChartData' => $tripsChartData,
            'driver_wallet' => $driver_wallet,
            'firebaseSettings' => $firebaseSettings,
        ];

        // ✅ Return different views based on map type
        if (get_map_settings('map_type') === 'open_street_map') {
            return Inertia::render('pages/approved_drivers/open-view_profile', $data);
        }

        $data['map_key'] = get_map_settings('google_map_key');
        return Inertia::render('pages/approved_drivers/view_profile', $data);
    }


    public function pendingDriverIndex() {
        $types = VehicleType::active()->get();
        $serviceLocations = ServiceLocation::active()->companyKey()->whereIn('id', get_user_location_ids(auth()->user()))->get(['id','name']);
        return Inertia::render('pages/pending_drivers/index',[
            'types'=>$types,
            'app_for'=>env("APP_FOR"),
            'serviceLocations' => $serviceLocations,
        ]);
    }

    public function pendingDriverViewDocument()
    {
        return Inertia::render('pages/pending_drivers/document',);
    }


    public function driverRatingIndex()
    {
        return Inertia::render('pages/drivers_rating/index',['app_for'=>env("APP_FOR"),]);
    }

    public function driverRatingList(QueryFilterContract $queryFilter)
    {
        $query = Driver::query();

        $results =  $queryFilter->builder($query)->customFilter(new DriverFilter())->paginate();
        $items = fractal($results->items(), new DriverProfileTransformer)->toArray();
        $results->setCollection(collect($items['data']));

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    public function viewDriverRating(Driver $driver)
    {

        return Inertia::render('pages/drivers_rating/view',
            ['driver'=>$driver,'app_for'=>env("APP_FOR"),]);
    }

    public function driverRatinghistory(Driver $driver, QueryFilterContract $queryFilter)
    {
        $limit = min(request('limit', 15), 100);

        $query = RequestModel::where('driver_id', $driver->id)
            ->where('user_rated', true)
            ->latest('created_at');

        $results = $queryFilter->setLimit($limit)
            ->builder($query)
            ->customFilter(new RequestFilter())
            ->paginate();

        return response()->json([
            'results' => $results->items(),
            'paginator' => [
                'current_page' => $results->currentPage(),
                'last_page' => $results->lastPage(),
                'total' => $results->total(),
            ],
        ]);
    }

 //delted request drivers
    public function deleteRequestDriversIndex() {
        return Inertia::render('pages/delete_request_drivers/index');
    }
    public function deleteRequestList(QueryFilterContract $queryFilter)
    {
        $query = Driver::whereHas('user',function($user_query){
            $user_query->whereNotNull('is_deleted_at');
        });

        $results =  $queryFilter->builder($query)->customFilter(new DriverFilter())->paginate();

        // dd($results);
        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }
    public function deleteRequestDriversViewDocument() {
        return Inertia::render('pages/delete_request_drivers/document');
    }

    public function deleteRequestDriversuploadDocument() {
        return Inertia::render('pages/approved_drivers/document_upload');
    }
    public function destroyDriver(Driver $driver)
    {
        // dd($driver);
        $driver->delete();
        $driver->user->delete();
        $this->database->getReference('drivers/driver_' . $driver->id)
                ->remove();

        return response()->json([
            'successMessage' => 'Driver deleted successfully',
        ]);
    }
//Driver Needed Documents
    public function driverNeededDocumentIndex()
    {
        $serviceLocations = get_user_locations(auth()->user());
        return Inertia::render('pages/driver_needed_documents/index', [
            'serviceLocations' => $serviceLocations,
        ]);
    }
    public function driverNeededDocumentList(Request $request)
    {
        $query = DriverNeededDocument::with('serviceLocation');

        if ($request->filled('service_location_id') && $request->service_location_id !== 'all') {
            $query = $query->where('service_location_id', $request->service_location_id);
        }

        $results = $query->paginate();

        foreach ($results->items() as $item) {
            $item->country = $item->serviceLocation?->name ?? 'N/A';
        }

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }
    public function driverNeededDocumentCreate()
    {
        $serviceLocations = get_user_locations(auth()->user());
        return Inertia::render('pages/driver_needed_documents/create', [
            'serviceLocations' => $serviceLocations,
        ]);
    }
    public function driverNeededDocumentStore(Request $request)
    {
        if(env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized',
            ],403);
        }
        // dd($request->all());
        $created_params = $request->only(['name', 'has_expiry_date', 'document_name_front','document_name_back','has_identify_number', 'identify_number_local_key', 'account_type', 'service_location_id']);

        // Convert the 'has_identify_number' and 'has_expiry_date' to boolean
        $created_params['has_identify_number'] = $request->has_identify_number == "1";
        $created_params['has_expiry_date'] = $request->has_expiry_date == "1";

        $created_params['image_type'] = $request->image_type;

        $created_params['is_editable'] = $request->is_editable;
        $created_params['is_required'] = $request->is_required;



        // Set identify_number_local_key based on has_identify_number
        if ($created_params['has_identify_number']) {
            $created_params['identify_number_locale_key'] = $request->identify_number_locale_key;
        } else {
            $created_params['identify_number_locale_key'] = null;
        }

        // Set the active status
        $created_params['active'] = true;

        // Create the new record
        $driver_needed_doc = DriverNeededDocument::create($created_params);
        $this->evaluateDriversDocumentApproval();

        // Optionally, return a response
        return response()->json([
            'successMessage' => 'Driver needed document created successfully.',
            'driver_needed_doc' => $driver_needed_doc,
        ], 201);
    }
    public function driverNeededDocumentEdit(DriverNeededDocument $driverNeededDocument)
    {
        $serviceLocations = get_user_locations(auth()->user());
        return Inertia::render(
            'pages/driver_needed_documents/create',
            [
                'driverNeededDocument' => $driverNeededDocument,
                'serviceLocations' => $serviceLocations,
            ]
        );
    }
    public function driverNeededDocumentUpdate(Request $request, DriverNeededDocument $driverNeededDocument)
    {
        if(env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized',
            ],403);
        }
        // dd($driverNeededDocument);
        $updated_params = $request->only(['name', 'has_expiry_date', 'has_identify_number', 'identify_number_local_key', 'account_type','document_name_front','document_name_back','service_location_id']);

        if ($updated_params['has_identify_number'])
        {
            $updated_params['identify_number_locale_key'] = $request->identify_number_locale_key;
        }else{
            $updated_params['identify_number_locale_key'] = null;
        }

        $updated_params['image_type'] = $request->image_type;

        $updated_params['is_editable'] = $request->is_editable;
        $updated_params['is_required'] = $request->is_required;


        // dd($updated_params);

        $driverNeededDocument->update($updated_params);

        $this->evaluateDriversDocumentApproval();

        // Optionally, return a response
        return response()->json([
            'successMessage' => 'Driver needed document Updated successfully.',
            'driver_needed_doc' => $driverNeededDocument,
        ], 201);
    }
    public function updateDocumentStatus(Request $request)
    {
        if(env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized',
            ],403);
        }
        // dd($request->all());
        DriverNeededDocument::where('id', $request->id)->update(['active'=> $request->status]);

        $this->evaluateDriversDocumentApproval();

        return response()->json([
            'successMessage' => 'DriverNeededDocument Document Status updated successfully',
        ]);


    }

    public function updateAndApprove(Driver $driverId)
    {
        $documentStatuses = $driverId->driverDocument->pluck('document_status');

         // Handle the case where no document statuses exist
        if ($documentStatuses->isEmpty()) {
            return response()->json(['failureMessage' => 'No documents found. Update not performed.']);
        }

        $allDocumentsApproved = $documentStatuses->every(function ($value) {
            return $value == 1;
        });
        // dd($allDocumentsApproved);
        if ($allDocumentsApproved)
        {
            $driverId->update(['approve'=>1]);

            return response()->json([
                'successMessage' => 'Driver  Approved successfully',
            ]);

        }else{
            // dd("Else ");

            return response()->json([
                'failureMessage' => 'Please Upload All Documents',
            ]);

        }
// dd($driverId);

    }

    public function destroyDriverDocument(DriverNeededDocument $driverNeededDocument)
    {

        if(env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'Driver Document deleted successfully',
            ],403);
        }
        $driverNeededDocument->delete();

        $this->evaluateDriversDocumentApproval();

        return response()->json([
            'successMessage' => 'Driver Document deleted successfully',
        ]);
    }

//Driver Needed Docs End
//withdrwal request List
    public function WithdrawalRequestDriversIndex()
    {
        return Inertia::render('pages/withdrawal_request_drivers/index',['app_for'=>env("APP_FOR"),]);
    }

    public function WithdrawalRequestDriversViewDetails(Driver $driver)
    {
        $walletBalance = $driver->driverWallet ? $driver->driverWallet->amount_balance : 0;

        $bankDetails = [
            'account_holder_name' => $driver->name,
        ];

        $methods = Method::with('fields')->get(); // Fetch all methods with their fields
        $bankInfos = $driver->bankInfoDetail;

        $formattedBankInfos = $methods->map(function ($method) use ($bankInfos) {
            $fields = $method->fields->map(function ($field) use ($bankInfos) {
                $info = $bankInfos->firstWhere('field_id', $field->id);

                return [
                    'field_name' => $field->input_field_name,
                    'value' => $info->value ?? null,
                ];
            });

            return [
                'method_name' => $method->method_name,
                'fields' => $fields,
            ];
        });

        // dd($formattedBankInfos);

        return Inertia::render('pages/withdrawal_request_drivers/view_in_detail', [
            'app_for' => env("APP_FOR"),
            'walletBalance' => $walletBalance,
            'bankDetails' => $bankDetails,
            'driver_id' => $driver->id,
            'formattedBankInfos' => $formattedBankInfos,
        ]);
    }

    public function WithdrawalRequestDriversList(QueryFilterContract $queryFilter)
    {


        $query = WalletWithdrawalRequest::whereHas('driverDetail.user',function($query){
            $query->companyKey();
            })->orderBy('created_at','desc')->with('driverDetail');

        $results =  $queryFilter->builder($query)->customFilter(new DriverFilter())->paginate();
        $items = fractal($results->items(), new WalletWithdrawalRequestsTransformer)->toArray();
        $results->setCollection(collect($items['data']));

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }
    //WithdrawalRequestAmount
    public function WithdrawalRequestAmount(QueryFilterContract $queryFilter, Driver $driver_id)
    {
        // Debugging driver_id for confirmation
        //dd($driver_id);

        $query = WalletWithdrawalRequest::whereHas('driverDetail.user', function($query) {
            $query->companyKey();
        })
        ->where('driver_id', $driver_id->id) // Filter by driver_id
        ->orderBy('created_at', 'desc')
        ->with('driverDetail');

        $results = $queryFilter->builder($query)->customFilter(new DriverFilter())->paginate();
        $items = fractal($results->items(), new WalletWithdrawalRequestsTransformer)->toArray();
        $results->setCollection(collect($items['data']));

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }
    public function updatePaymentStatus(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:wallet_withdrawal_requests,id',
            'status' => 'required|in:approved,declined',
        ]);

        $wallet_withdrawal_request = WalletWithdrawalRequest::findOrFail($request->id);

        if ($request->status === 'approved') {
            // Handle approval logic
            $driver_wallet = DriverWallet::firstOrCreate(['user_id' => $wallet_withdrawal_request->driver_id]);
            $driver_wallet->amount_spent += $wallet_withdrawal_request->requested_amount;
            $driver_wallet->amount_balance -= $wallet_withdrawal_request->requested_amount;
            $driver_wallet->save();

             // Generate transaction_id
                 $transaction_id = str_random(6);

            $wallet_withdrawal_request->driverDetail->driverWalletHistory()->create([
                'amount' => $wallet_withdrawal_request->requested_amount,
                'transaction_id' => $transaction_id,
                'remarks' => WalletRemarks::WITHDRAWN_FROM_WALLET,
                'is_credit' => false,
            ]);

            $wallet_withdrawal_request->status = 1; // Approved

            $user = $driver_wallet->driver->user;
            // $title = custom_trans('payment_credited',[],$user->lang);
            // $body = custom_trans('payment_credited_body',[],$user->lang);
            // $push_data = ['notification_enum'=>"payment_credited"];

            $currency = $user->countryDetail()->pluck('currency_symbol')->first();


            $notification = DB::table('notification_channels')
            ->where('topics', 'Driver Withdrawal Request Approval') // Match the correct topic
            ->first();

            //   send push notification
                if ($notification && $notification->push_notification == 1) {

                     // Determine the user's language or default to 'en'
                    $userLang = $user->lang ?? 'en';

                    // Fetch the translation based on user language or fall back to 'en'
                    $translation = DB::table('notification_channels_translations')
                        ->where('notification_channel_id', $notification->id)
                        ->where('locale', $userLang)
                        ->first();

                    // If no translation exists, fetch the default language (English)
                    if (!$translation) {
                        $translation = DB::table('notification_channels_translations')
                            ->where('notification_channel_id', $notification->id)
                            ->where('locale', 'en')
                            ->first();
                    }

                    $title =  $translation->push_title ?? $notification->push_title;
                    $body = strip_tags($translation->push_body ?? $notification->push_body);
                    $push_data = ['notification_enum'=>"payment_credited"];
                    dispatch(new SendPushNotification($user, $title, $body,$push_data));
                }

                //   send email account approved
                if (!empty($user->email)) {
                SendDriverWithdrawalAcceptMailNotification::dispatch($user, $transaction_id, $currency, $wallet_withdrawal_request, $driver_wallet);
                }


            // dispatch(new SendPushNotification($user, $title, $body,$push_data));

        } elseif ($request->status === 'declined') {
            $wallet_withdrawal_request->status = 2; // Declined

            $driver_wallet = DriverWallet::firstOrCreate(['user_id' => $wallet_withdrawal_request->driver_id]);


            $user = $driver_wallet->driver->user;
            // $title = custom_trans('payment_declained',[],$user->lang);
            // $body = custom_trans('payment_declained_body',[],$user->lang);
            // $push_data = ['notification_enum'=>"payment_declained"];

            $notification = DB::table('notification_channels')
            ->where('topics', 'Driver Withdrawal Request Decline') // Match the correct topic
            ->first();
            //   send push notification
                if ($notification && $notification->push_notification == 1) {
                     // Determine the user's language or default to 'en'
                    $userLang = $user->lang ?? 'en';
                    // dd($userLang);

                    // Fetch the translation based on user language or fall back to 'en'
                    $translation = DB::table('notification_channels_translations')
                        ->where('notification_channel_id', $notification->id)
                        ->where('locale', $userLang)
                        ->first();

                    // If no translation exists, fetch the default language (English)
                    if (!$translation) {
                        $translation = DB::table('notification_channels_translations')
                            ->where('notification_channel_id', $notification->id)
                            ->where('locale', 'en')
                            ->first();
                    }


                    $title =  $translation->push_title ?? $notification->push_title;
                    $body = strip_tags($translation->push_body ?? $notification->push_body);
                        $push_data = ['notification_enum'=>"payment_declained"];
                    dispatch(new SendPushNotification($user, $title, $body,$push_data));
                }

                // send the mail withdrawal decline
                if (!empty($user->email)) {
                SendDriverWithdrawalDeclineMailNotification::dispatch($user);
                }
            // dispatch(new SendPushNotification($user, $title, $body,$push_data));

        }

        $wallet_withdrawal_request->payment_status = $request->status;
        $wallet_withdrawal_request->save();

        return response()->json([
            'successMessage' => 'Driver payment status updated successfully.',
        ]);
    }



    public function negativeBalanceDriversIndex()
    {
        return Inertia::render('pages/negative_balance_drivers/index',['app_for'=>env("APP_FOR"),]);
    }

    public function negativeBalanceDriversList(QueryFilterContract $queryFilter)
    {

        $threshould_value = get_settings('driver_wallet_minimum_amount_to_get_an_order') ?? -300;
        // dd($threshould_value);

        $query = Driver::orderBy('created_at', 'desc')->where('owner_id', null)->whereHas('driverWallet',function($query)use($threshould_value){
            $query->where('amount_balance','<',$threshould_value);
        });

        $results =  $queryFilter->builder($query)->customFilter(new DriverFilter())->paginate();
        $items = fractal($results->items(), new DriverProfileTransformer)->toArray();
        $results->setCollection(collect($items['data']));

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    public function negativeBalanceDriverPaymentHistory(Driver $driver)
    {
        $currency = $driver->user->countryDetail()->pluck('currency_symbol');

        $driver_date = $driver->getConvertedCreatedAtAttribute();

        $driver_wallet = $driver->driverWallet;


        return Inertia::render('pages/negative_balance_drivers/view_profile',
         ['driver'=>$driver,
        'driver_date'=>$driver_date,
        'currency'=>$currency,
        'app_for'=>env("APP_FOR"),
        'driver_wallet'=>$driver_wallet,
        ]);


    }

    // walletHistoryList
    public function walletHistoryList(Driver $driver)
    {

        // dd($driver);
        $limit = min(request('limit', 15), 100); // safety cap

        $results = $driver->driverWalletHistory()
            ->latest('created_at')
            ->paginate($limit);

        $items = fractal($results, new DriverWalletHistoryTransformer())
            ->toArray();

        return response()->json([
            'results' => $items['data'] ?? [],
            'paginator' => [
                'current_page' => $results->currentPage(),
                'last_page' => $results->lastPage(),
                'total' => $results->total(),
            ],
        ]);
    }

    public function walletAddAmount(Request $request, Driver $driver)
    {
        $request->validate([
            'amount' => 'required|numeric',
            'operation' => 'required|in:add,subtract'
        ]);

        $driver_wallet = $driver->driverWallet;

        if (!$driver_wallet) {
            // Create a new wallet for the driver
            $driver_wallet = $driver->driverWallet()->create([
                // Add the necessary fields and their default values
                'amount_added' => 0,
                'amount_balance' => 0,
                'amount_spent' => 0,
            ]);
        }

        $amount = $request->input('amount');
        $operation = $request->input('operation');
        $transaction_id = str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);

        if ($operation === 'subtract' && $driver_wallet->amount_balance < $amount) {
            return response()->json(['message' => 'Insufficient funds'], 400);
        }


        if ($operation === 'add') {
            $driver_wallet->amount_added += $amount;
            $driver_wallet->amount_balance += $amount;
            $is_credit = true;
            $remarks = WalletRemarks::MONEY_DEPOSITED_TO_E_WALLET_FROM_ADMIN;
        } else {
            $driver_wallet->amount_balance -= $amount;
            $driver_wallet->amount_spent += $amount;
            $is_credit = false;
            $remarks = WalletRemarks::WITHDRAWN_FROM_WALLET;
        }

        $driver_wallet->save();

        DriverWalletHistory::create([
            'user_id' => $driver->id,
            'amount' => $amount,
            'transaction_id' => $transaction_id,
            'remarks' => $remarks,
            'is_credit' => $is_credit,
        ]);

        $currency = $driver->user->countryDetail()->pluck('currency_symbol')->first();

        // send mail wallet amount added
        if (!empty($driver->email)) {
        SendDriverWalletAmountMailNotification::dispatch($driver, $transaction_id, $currency, $amount, $driver_wallet);
        }
        return response()->json(['message' => 'Amount adjusted successfully', 'transaction_id' => $transaction_id], 200);
    }
    public function requestList( QueryFilterContract $queryFilter, Driver $driver)
    {
        static $cachedColumns = null;

        if (!$cachedColumns) {
            $cachedColumns = collect(Schema::getColumnListing('requests'))
                ->reject(fn($col) => $col === 'poly_line')
                ->toArray();
        }

        $limit = min(request('limit', 15), 100);

        $query = RequestModel::select($cachedColumns)
            ->where('driver_id', $driver->id)
            ->latest('created_at');

        // Apply filters and paginate
        $requests = $queryFilter->builder($query)
            ->customFilter(new RequestFilter())
            ->paginate($limit);

        return response()->json([
            'requests' => $requests->items(),
            'paginator' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'total' => $requests->total(),
            ],
        ]);
    }
    // public function list(QueryFilterContract $queryFilter, Request $request){

    // }


    // public function driverLevelUpIndex()
    public function driverLevelUpIndex(ZoneType $zoneType)
    {
        $show_driver_level_feature = get_settings('show_driver_level_feature') == 1;
        $reward_point_value = get_settings('reward_point_value');
        $minimun_reward_point = get_settings('minimun_reward_point');
        $currency_symbol = get_settings('currency_symbol');

        return Inertia::render('pages/driver_levelup/index',[
            'show_driver_level_feature'=>$show_driver_level_feature,
            'reward_point_value'=>$reward_point_value,
            'minimun_reward_point'=>$minimun_reward_point,
            'app_for'=>env("APP_FOR"),
            'currency_symbol'=>$currency_symbol,
            'zone_type' => $zoneType
        ]);
    }
    public function driverLevelList(QueryFilterContract $queryFilter)
    // public function driverLevelList(ZoneType $zoneType,QueryFilterContract $queryFilter)
    {
        $query = DriverLevelUp::where('zone_type_id',request()->zone_type_id)->orderBy('level','ASC');

        // $query = $zoneType->levelDetail()->orderBy('level','ASC');
        $results =  $queryFilter->builder($query)->paginate();

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }
    public function settingsUpdate(Request $request)
    {
        $settings = Setting::where('category', 'general')->where('name', $request->id)->first();

        if($settings){
            $settings->update(['value'=>$request->status]);
        }else{
            Setting::create(['category'=>'general','name'=>$request->id,'value'=>$request->status]);

        }

        return response()->json([
            'successMessage' => 'status updated successfully',
        ]);
    }
    public function driverLevelStore(Request $request)
    {
        $params = $request->validate([
            'name' => 'required',
            'level' => 'required',
            'reward' => 'required',
            'is_min_ride_amount_complete' => 'required',
            'is_min_ride_complete' => 'required',
            'reward_type' => 'required',
            'min_ride_amount' => 'required_if:is_min_ride_amount_complete,true',
            'amount_points' => 'required_if:is_min_ride_amount_complete,true',
            'min_ride_count' => 'required_if:is_min_ride_complete,true',
            'ride_points' => 'required_if:is_min_ride_complete,true',
            'image' => 'required',
            'zone_type_id' => 'required',
        ]);

        if ($uploadedFile = $request->file('image')) {
            $params['image'] = $this->imageUploader->file($uploadedFile)
                ->saveDriverLevelImage();
        }

        $level = \Illuminate\Support\Facades\DB::transaction(function () use ($params) {
            $existing = DriverLevelUp::where('zone_type_id', $params['zone_type_id'])
                ->where('level', $params['level'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            return DriverLevelUp::create($params);
        });

        return response()->json([
            'successMessage' => 'Driver Level created successfully.',
            'level' => $level,
        ], 201);
    }
    // public function driverLevelUpCreate()
    // {
    //     $level = DriverLevelUp::orderBy('created_at','DESC')->count();
    //     return Inertia::render('pages/driver_levelup/create',['lastLevel'=> $level]);
    // }
    public function driverLevelUpCreate(ZoneType $zoneType)
{
    $level = DriverLevelUp::where('zone_type_id', $zoneType->id)
                          ->orderBy('created_at', 'DESC')
                          ->count();

    return Inertia::render('pages/driver_levelup/create', [
        'lastLevel' => $level,
        'zone_type' => $zoneType
    ]);
}

    public function driverLevelEdit(DriverLevelUp $level)
    {
        $zone_type = $level->zoneTypeDetail;
        return Inertia::render('pages/driver_levelup/create',['level'=> $level,
    'zone_type'=> $zone_type]);
    }
    public function driverLevelUpdate(DriverLevelUp $level,Request $request)
    {
        $params = $request->validate([
            'name' => 'required',
            'level' => 'required',
            'reward' => 'required',
            'reward_type' => 'required',
            'is_min_ride_amount_complete' => 'required',
            'is_min_ride_complete' => 'required',
            'min_ride_amount' => 'required_if:is_min_ride_amount_complete,true',
            'amount_points' => 'required_if:is_min_ride_amount_complete,true',
            'min_ride_count' => 'required_if:is_min_ride_complete,true',
            'zone_type_id' => 'required',
            'ride_points' => 'required_if:is_min_ride_complete,true',
        ]);

        if ($uploadedFile = $request->file('image')) {
            $params['image'] = $this->imageUploader->file($uploadedFile)
                ->saveDriverLevelImage();
        }

        $level->update($params);

        return response()->json([
            'successMessage' => 'Driver Level updated successfully.',
            'level' => $level,
        ], 201);
    }

    public function driverLevelDelete(DriverLevelUp $level)
    {
        $level->delete();

        return response()->json([
            'successMessage' => 'Driver Level Deleted successfully.',
        ], 201);
    }
    public function restoreUser($id)
    {
        $user = User::withTrashed()->find($id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $user->update(['is_deleted_at' => null,'active'=>1]);
        $user->driver->update(['is_deleted_at' => null,'active'=>0]);

        return response()->json(['message' => 'User restored successfully']);
    }

    public function paymentIndex()
    {
        return Inertia::render('pages/payment_history/index');
    }

    public function userlist(QueryFilterContract $queryFilter, Request $request)
    {

        $type = $request->type ?? 'user';

        if ($type === 'user') {
            // $query = User::query();
            $query = User::belongsTorole(Role::USER);
            $filter = new UserFilter;
        } elseif ($type === 'driver') {
            $query = Driver::query();
            $filter = new DriverFilter;
        } else {
            $query = Owner::query();
            $filter = new OwnerFilter;
        }

        $results = $queryFilter->builder($query)->customFilter($filter)->paginate();

        //dd($results);

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
   }
    public function DownloadDriverReport(Driver $driver, Request $request)
    {

        // Initialize the query
        $query = RequestModel::where('driver_id', $driver->id);
        // Apply sorting (you can customize this as per your requirement)
        $query->orderBy('created_at', 'desc');

        // Get the filtered data
        $requests = $query->get();
        // dd("Vfckm");
        return Excel::download(
            new RequestExport($requests),
            $driver->id . '_requests.xlsx',
            \Maatwebsite\Excel\Excel::XLSX
        );
    }
    public function evaluateDriversDocumentApproval()
    {
        Driver::chunk(100, function ($drivers) {
            foreach ($drivers as $driver) {
                $is_fleet = $driver->owner_id ? true : false;

                $needed_query = DriverNeededDocument::where('active', true)->where('is_required', true);
                if ($is_fleet) {
                    $needed_query->where(function ($query) {
                        $query->where('account_type', 'fleet_driver')->orWhere('account_type', 'both');
                    });
                } else {
                    $needed_query->where(function ($query) {
                        $query->where('account_type', 'individual')->orWhere('account_type', 'both');
                    });
                }
                $needed_count = $needed_query->where('service_location_id', $driver->service_location_id)->count();

                $driver_count = $driver->driverDocument()
                    ->where('document_status', 1)
                    ->whereHas('driverNeededDocuments', function ($query) use ($is_fleet, $driver) {
                        $query->where('active', true)->where('is_required', true)->where('service_location_id', $driver->service_location_id);
                        if ($is_fleet) {
                            $query->where(function ($q) {
                                $q->where('account_type', 'fleet_driver')->orWhere('account_type', 'both');
                            });
                        } else {
                            $query->where(function ($q) {
                                $q->where('account_type', 'individual')->orWhere('account_type', 'both');
                            });
                        }
                    })->count();

                if ($driver->approve == 1 && $driver_count < $needed_count) {
                    // Disapprove
                    $driver->update(['approve' => 0]);
                    if ($this->database) {
                        $this->database->getReference('drivers/driver_' . $driver->id)
                            ->update(['approve' => 0, 'updated_at' => Database::SERVER_TIMESTAMP]);
                    }
                } elseif ($driver->approve == 0 && $driver_count == $needed_count && $needed_count > 0) {
                    // Approve
                    $driver->update(['approve' => 1, 'reason' => null]);
                    if ($this->database) {
                        $this->database->getReference('drivers/driver_' . $driver->id)
                            ->update(['approve' => 1, 'updated_at' => Database::SERVER_TIMESTAMP]);
                    }
                }
            }
        });
    }

    public function frachiselist(QueryFilterContract $queryFilter)
    {
        $columns = Schema::getColumnListing('drivers'); // Get all columns
        $filteredColumns = array_diff($columns, ['route_coordinates']); // Exclude route_coordinates

        if (auth()->user()->hasRole('owner')) {
            $owner = auth()->user()->owner->id;
            $query = Driver::where('driver_owner_id', $owner)
                ->whereHas('user', function ($user_query) {
                    $user_query->whereNull('is_deleted_at');
                })
                ->select($filteredColumns)
                ->with('driverOwner');
        } else {
            $query = Driver::whereNull('owner_id')
                ->whereNotNull('driver_owner_id')
                ->whereHas('user', function ($user_query) {
                    $user_query->whereNull('is_deleted_at');
                })
                ->select($filteredColumns)
                ->orderBy('created_at', 'DESC')
                ->with('driverOwner');
        }

        $results = $queryFilter->builder($query)->customFilter(new DriverFilter())->paginate();

        $drivers = $results->items();

        // Manually attach referred_by_name and converted_created_at
        foreach ($drivers as $driver) {
            $driverUser = $driver->user;
            if ($driverUser && $driverUser->referred_by) {
                $refUser = User::find($driverUser->referred_by);
                $driverUser->referred_by_name = $refUser ? $refUser->name : null;
            } else {
                if ($driverUser) {
                    $driverUser->referred_by_name = null;
                }
            }

            // Surface franchiser/company name for the frontend
            $driver->onwer = $driver->driverOwner ? $driver->driverOwner->company_name : null;
            $driver->converted_created_at = $driver->converted_created_at;
        }

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    public function storedriver(Request $request)
    {
        // Validate the incoming request
        $created_params = $request->validate([
            'name' => 'required',
            'service_location_id' => 'required',
            'vehicle_type' => 'required',
            'car_color' => 'required',
            'car_number' => 'required',
            'transport_type' => 'required',
            'country' => 'required',
            'mobile'=>'required|mobile_number|min:8',
            'email' => 'required',
            'gender' => 'required',
            'commission_group_id' => 'nullable|exists:driver_commission_groups,id',
            // 'profile_picture' => 'required'
        ]);
        $created_params['commission_group_id'] = $request->filled('commission_group_id') ? $request->commission_group_id : null;

        $ownerId = $request->driver_owner_id;
        if (!Owner::where('id', $ownerId)->exists()) {
            return redirect()->back()->with('error', 'Something Went Wrong');

        }
        $owner = Owner::where('id', $ownerId)->first();

        $totalDrivers = Driver::where('driver_owner_id', $owner->id)->count();

        $totalDriversUnderOwnerId = Driver::where('owner_id', $owner->id)->count();
        $totalDriversOverall = $totalDrivers + $totalDriversUnderOwnerId;


        if ($totalDriversOverall >= $owner->no_of_vehicle) {
            return redirect()->back()->with('error', 'You have reached the maximum number of drivers allowed.');
        }

        $created_params['driver_owner_id'] = $owner->id;

        $created_params['custom_make'] = $request->vehicle_make;
        $created_params['custom_model'] = $request->vehicle_model;

        // Hash the password
        $created_params['password'] = bcrypt($request->input('password'));

        // New drivers start offline until they toggle online in the Driver app
        $created_params['active'] = false;

        if ($this->checkEmailExists($request->email)) {
            return redirect()->back()->withInput()->with('error', 'Provided email has already been taken.');
        }
        if ($this->checkMobileExists($request->mobile)->getData()->exists) {
            return redirect()->back()->withInput()->with('error', 'Provided mobile number has already been taken.');
        }
        if (\App\Support\UniqueIdentityGuard::carNumberExists($request->input('car_number'))) {
            return redirect()->back()->withInput()->with('error', 'This vehicle number is already registered with another driver.');
        }

        // Handle the profile picture upload
        $profile_picture = null;
        if ($uploadedFile = $request->file('profile_picture')) {
            $profile_picture = $this->imageUploader->file($uploadedFile)
                ->saveProfilePicture();
        }

            // Create the User
            $user = User::create([
                'name' => $request->input('name'),
                'email' => $request->input('email'),
                'mobile' => $request->input('mobile'),
                'mobile_confirmed' => true,
                'password' => bcrypt($request->input('password')),
                'refferal_code' => str_random(6),
                'country' => $request->input('country'),
                'profile_picture' => $profile_picture,

            ]);

        // Set the user_id in created_params
        $created_params['user_id'] = $user->id;

        // Create a new Driver (don't manually set the 'id' field)
        $driver = Driver::create($created_params);

        $driver->driverWallet()->create(['amount_added'=>0]);
        $driver->user->rewardPoint()->create(['amount'=>0]);


       // Create drivers vehicle data
       if($request->has('vehicle_type'))
       {
               $driver->driverVehicleTypeDetail()->create(['vehicle_type'=>$request->vehicle_type]);
       }
        // Assign the role
        $user->attachRole('driver');

        // Optionally, return a response
        return redirect()->back()->with('success', 'Driver added successfully!');

    }

    public function franchiseapprovedDriverIndex()
    {
        $types = VehicleType::active()->get();
        $serviceLocations = ServiceLocation::active()->get();

        $firebaseKeys = [
            'firebase_api_key', 'firebase_auth_domain', 'firebase_database_url',
            'firebase_project_id', 'firebase_storage_bucket',
            'firebase_messaging_sender_id', 'firebase_app_id'
        ];
        $firebaseSettings = [];
        foreach ($firebaseKeys as $key) {
            $firebaseSettings[$key] = get_firebase_settings($key);
        }

        return Inertia::render('pages/approved_drivers/franchise',[
            'types' => $types,
            'app_for'=>env("APP_FOR"),
            'serviceLocations'=>$serviceLocations,
            'firebaseSettings'=>$firebaseSettings,
        ]);
    }


    public function myRequests()
    {
        $owner = null;
        $walletRequests = collect();
        $isOwner = auth()->user()->hasRole('owner');

        if ($isOwner) {
            $owner = auth()->user()->owner;
            if ($owner) {
                $walletRequests = WalletRequest::where('franchise_id', $owner->id)
                    ->latest()
                    ->get();
            }
        } else {
            $walletRequests = WalletRequest::with('franchiser')->latest()->get();
        }

        $view = $isOwner ? 'pages/approved_drivers/request' : 'pages/approved_drivers/requests';

        return Inertia::render($view, [
            'walletRequests' => $walletRequests,
            'owner' => $owner,
        ]);
    }


    public function updateRequestStatus(Request $request, $id)
    {
        $walletRequest = WalletRequest::findOrFail($id);

        if ($request->status == 'approved' && $walletRequest->franchiser) {
            $walletRequest->franchiser->owner_wallet -= $walletRequest->amount;
            $walletRequest->franchiser->total_withdraw_amount += $walletRequest->amount;
            $walletRequest->franchiser->save();
        }

        $walletRequest->status = $request->status;
        $walletRequest->save();

        return redirect()->back()->with('successMessage', 'Wallet request updated successfully.');
    }

    public function storeWalletRequest(Request $request)
    {
        $request->validate(['amount' => 'required|numeric|min:500']);

        $owner = auth()->user()->owner;
        if (!$owner) {
            return response()->json(['message' => 'Not an owner account.'], 403);
        }

        WalletRequest::create([
            'franchise_id' => $owner->id,
            'amount' => $request->amount,
            'status' => 'pending',
        ]);

        return response()->json(['message' => 'Wallet request submitted successfully.']);
    }

    public function driverRechargeRequest(Request $request){
        $type=$request->type ? $request->type : 'drivers';
        return Inertia::render('pages/driver_recharge_request/index',['app_for'=>env("APP_FOR"),'user_type'=>$type]);
    }

    public function driverBannerPromotionView(Request $request){
         $type=$request->type ? $request->type : 'drivers';
        return Inertia::render('pages/driver_banner_promotion/index',['app_for'=>env("APP_FOR"),'user_type'=>$type]);
    }

    public function driverBannerPromotionList(Request $request){
    $limit     = $request->input('limit', 10);
    $search    = $request->input('search');
    $type      = $request->input('user_type');
    $driverId  = $request->input('driver_id');
    $userId    = $request->input('user_id');

    $query = DB::table('driver_banner_promotions as dbp')
        ->join('users as u', 'u.id', '=', 'dbp.user_id')
        ->leftJoin('drivers as dr', 'dr.user_id', '=', 'dbp.user_id')
        ->leftJoin('owners as ow', 'ow.user_id', '=', 'dbp.user_id')
        ->select(
            'dbp.id',
            'dbp.user_id',
            'dbp.banner_promotion_plan',
            'dbp.status',
            'dbp.bonus_amount',
            'dbp.admin_remarks',
            'dbp.created_at',
            'u.name as name',
            'u.mobile as mobile',
            'dr.id as driver_id',
            'ow.id as owner_id',
            DB::raw("CONCAT('storage/', dbp.image) as image_url")
        )
        ->orderBy('dbp.id', 'desc');

    // ZW5: zone filter
    if ($zwZone = $request->input('zone_id')) {
        $query->where(function ($w) use ($zwZone) { $w->where('dr.zone_id', $zwZone)->orWhere('u.zone_id', $zwZone); });
    }

    // Search filter
    if (!empty($search)) {
        $query->where(function ($q) use ($search) {
            $q->where('u.name', 'like', "%{$search}%")
              ->orWhere('u.mobile', 'like', "%{$search}%");
        });
    }

    // Filter by driver or user
    if (!empty($driverId)) {
        $query->where('dr.id', $driverId);
    }

    if (!empty($userId)) {
        $query->where('dbp.user_id', $userId);
    }

    // Paginate results
    $results = $query->paginate($limit);

    // Attach detailed records (child table) with status
    $promotions = $results->items();

    foreach ($promotions as $promo) {
        $promo->details = DB::table('driver_banner_promotions_detail as dbpd')
            ->where('dbpd.driver_banner_promotion_id', $promo->id)
            ->select(
                'dbpd.id',
                'dbpd.image',
                DB::raw("CONCAT('/', dbpd.image) as image_url"),
                'dbpd.status',
                'dbpd.admin_remarks',
                'dbpd.submission_date',
                'dbpd.created_at'
            )
            ->orderBy('dbpd.submission_date', 'asc')
            ->get();

        // Calculate statistics
        $totalSubmissions = count($promo->details);
        $approvedCount = collect($promo->details)->where('status', 'approved')->count();
        $pendingCount = collect($promo->details)->where('status', 'pending')->count();
        $rejectedCount = collect($promo->details)->where('status', 'rejected')->count();
        $maxDays = $promo->banner_promotion_plan === 'weekly' ? 7 : 30;

        $promo->statistics = [
            'total_submissions' => $totalSubmissions,
            'approved_count' => $approvedCount,
            'pending_count' => $pendingCount,
            'rejected_count' => $rejectedCount,
            'required_days' => $maxDays,
            'progress_percentage' => $maxDays > 0 ? round(($approvedCount / $maxDays) * 100, 2) : 0,
        ];
    }

    // Response
    return response()->json([
        'results' => $promotions,
        'paginator' => [
            'total'        => $results->total(),
            'per_page'     => $results->perPage(),
            'current_page' => $results->currentPage(),
            'last_page'    => $results->lastPage(),
        ],
    ]);
}

    // Update daily banner submission status
    public function updateDailyBannerStatus(Request $request)
    {
        $request->validate([
            'detail_id' => 'required|integer|exists:driver_banner_promotions_detail,id',
            'status' => 'required|string|in:pending,approved,rejected',
            'admin_remarks' => 'nullable|string',
        ]);

        $detail = DB::table('driver_banner_promotions_detail')
            ->where('id', $request->detail_id)
            ->first();

        if (!$detail) {
            return response()->json(['success' => false, 'message' => 'Banner submission not found'], 404);
        }

        // Update the daily submission status
        DB::table('driver_banner_promotions_detail')
            ->where('id', $request->detail_id)
            ->update([
                'status' => $request->status,
                'admin_remarks' => $request->admin_remarks,
                'updated_at' => now(),
            ]);

        // Check if the entire promotion period is complete
        $promotion = DB::table('driver_banner_promotions')
            ->where('id', $detail->driver_banner_promotion_id)
            ->first();

        if ($promotion) {
            $this->checkAndCompletePromotion($promotion->id);
        }

        return response()->json([
            'success' => true,
            'message' => 'Daily banner status updated successfully.',
        ]);
    }

    // Edit submission date for testing purposes (Admin only)
    public function editBannerSubmissionDate(Request $request)
    {
        $request->validate([
            'detail_id' => 'required|integer|exists:driver_banner_promotions_detail,id',
            'submission_date' => 'required|date',
        ]);

        $detail = DB::table('driver_banner_promotions_detail')
            ->where('id', $request->detail_id)
            ->first();

        if (!$detail) {
            return response()->json(['success' => false, 'message' => 'Banner submission not found'], 404);
        }

        // Check if the new date already exists for this promotion
        $existingDate = DB::table('driver_banner_promotions_detail')
            ->where('driver_banner_promotion_id', $detail->driver_banner_promotion_id)
            ->where('submission_date', $request->submission_date)
            ->where('id', '!=', $request->detail_id)
            ->first();

        if ($existingDate) {
            return response()->json([
                'success' => false,
                'message' => 'A banner already exists for this date. Please choose a different date.'
            ], 422);
        }

        // Update the submission date
        DB::table('driver_banner_promotions_detail')
            ->where('id', $request->detail_id)
            ->update([
                'submission_date' => $request->submission_date,
                'updated_at' => now(),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Submission date updated successfully.',
        ]);
    }

    // Helper method to check if promotion is complete and award bonus
    private function checkAndCompletePromotion($promotionId)
    {
        $promotion = DB::table('driver_banner_promotions')->where('id', $promotionId)->first();

        if (!$promotion || $promotion->status !== 'pending') {
            return;
        }

        $maxDays = $promotion->banner_promotion_plan === 'weekly' ? 7 : 30;

        // Count approved submissions
        $approvedCount = DB::table('driver_banner_promotions_detail')
            ->where('driver_banner_promotion_id', $promotionId)
            ->where('status', 'approved')
            ->count();

        // Check if all required days are approved
        if ($approvedCount >= $maxDays) {
            // Mark promotion as approved
            DB::table('driver_banner_promotions')
                ->where('id', $promotionId)
                ->update([
                    'status' => 'approved',
                    'admin_remarks' => 'All required banners approved. Bonus awarded.',
                    'updated_at' => now(),
                ]);

            // Award bonus to driver wallet
            $user = User::where('id', $promotion->user_id)->first();

            if ($user && $user->driver) {
                $driver_wallet = $user->driver->driverWallet;

                if (!$driver_wallet) {
                    $driver_wallet = $user->driver->driverWallet()->create([
                        'amount_added' => 0,
                        'amount_balance' => 0,
                        'amount_spent' => 0,
                    ]);
                }

                // Credit wallet
                $driver_wallet->amount_added += $promotion->bonus_amount;
                $driver_wallet->amount_balance += $promotion->bonus_amount;
                $driver_wallet->save();

                // Create wallet history
                $transaction_id = str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);

                DriverWalletHistory::create([
                    'user_id' => $user->driver->id,
                    'amount' => $promotion->bonus_amount,
                    'transaction_id' => $transaction_id,
                    'banner_promotion_transaction_id' => $promotionId,
                    'remarks' => ucfirst($promotion->banner_promotion_plan) . ' Banner Promotion Completed - Bonus Awarded',
                    'is_credit' => true,
                ]);

                // Send notification email
                $currency = $user->countryDetail()->pluck('currency_symbol')->first();
                if (!empty($user->email)) {
                    SendDriverWalletAmountMailNotification::dispatch(
                        $user->driver,
                        $transaction_id,
                        $currency,
                        $promotion->bonus_amount,
                        $driver_wallet
                    );
                }
            }
        }
    }

    // Legacy method for approving/rejecting entire promotion (kept for backward compatibility)
    public function bannerPromotionupdateStatus(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:driver_banner_promotions,id',
            'status' => 'required|string|in:pending,approved,rejected',
            'bonus_amount' => 'nullable|numeric|min:0',
        ]);

        $data = [
            'status' => $request->status,
            'admin_remarks' => $request->admin_remarks,
            'updated_at' => now(),
        ];

        $checkBannerPromotion = DB::table('driver_banner_promotions')
            ->where('id', $request->id)
            ->first();

        if ($request->status === 'approved' && $request->filled('bonus_amount')) {
            $data['bonus_amount'] = $request->bonus_amount;
        }

        $status = $request->status;
        $previousStatus = $checkBannerPromotion->status;
        $amount = $checkBannerPromotion->bonus_amount;
        $id = $request->id;

        // DRIVER RECHARGE
        $user = User::where('id', $checkBannerPromotion->user_id)->first();
        if (!$user || !$user->driver) {
            return response()->json(['message' => 'Driver not found'], 404);
        }

        $driver_wallet = $user->driver->driverWallet;
        if (!$driver_wallet) {
            $driver_wallet = $user->driver->driverWallet()->create([
                'amount_added' => 0,
                'amount_balance' => 0,
                'amount_spent' => 0,
            ]);
        }

        $transaction_id = str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);

        // Find existing wallet history for this request
        $wallet_history = DriverWalletHistory::where('banner_promotion_transaction_id', $id)->first();

        // Handle transitions
        if ($status === 'approved' && in_array($previousStatus, ['pending', 'rejected'])) {
            // credit wallet
            $driver_wallet->amount_added += $amount;
            $driver_wallet->amount_balance += $amount;
            $driver_wallet->save();

            if ($wallet_history) {
                // update existing history
                $wallet_history->update([
                    'is_credit' => true,
                    'remarks' => 'Banner Promotion Re-Approved by Admin',
                ]);
            } else {
                // create new history
                DriverWalletHistory::create([
                    'user_id' => $user->driver->id,
                    'amount' => $amount,
                    'transaction_id' => $transaction_id,
                    'banner_promotion_transaction_id' => $id,
                    'remarks' => 'Banner Promotion Approved by Admin',
                    'is_credit' => true,
                ]);
            }
        } elseif ($status === 'rejected' && $previousStatus === 'approved') {
            // debit wallet (deduct)
            $driver_wallet->amount_added -= $amount;
            $driver_wallet->amount_balance -= $amount;
            $driver_wallet->save();

            if ($wallet_history) {
                // update existing history instead of delete
                $wallet_history->update([
                    'is_credit' => false,
                    'remarks' => 'Banner Promotion Disapproved by Admin (Amount Deducted)',
                ]);
            } else {
                DriverWalletHistory::create([
                    'user_id' => $user->driver->id,
                    'amount' => $amount,
                    'transaction_id' => $transaction_id,
                    'banner_promotion_transaction_id' => $id,
                    'remarks' => 'Banner Promotion Disapproved by Admin (Amount Deducted)',
                    'is_credit' => false,
                ]);
            }
        }

        // Send notification mail only on approval
        if ($status === 'approved') {
            $currency = $user->countryDetail()->pluck('currency_symbol')->first();
            if (!empty($user->email)) {
                SendDriverWalletAmountMailNotification::dispatch(
                    $user->driver,
                    $transaction_id,
                    $currency,
                    $amount,
                    $driver_wallet
                );
            }
        }

        DB::table('driver_banner_promotions')
            ->where('id', $request->id)
            ->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Banner promotion status updated successfully.',
            'data' => $data,
        ]);
    }

    public function index(Request $request){
        $limit = $request->input('limit', 10);
        $search = $request->input('search');
        $type = $request->input('user_type');

        if ($type === 'drivers') {
            $type = rtrim($type, 's'); // becomes "driver"
        }

        // Map 'customers' to 'user' since that's how it's stored in the database
        if ($type === 'customers') {
            $type = 'user';
        }

        $driverId = $request->input('driver_id');
        $userId = $request->input('user_id');
        if($type=='owners'){
            $userId =Owner::where('id',$userId)->value('user_id');
        }

        $query = DB::table('recharge_requests as rr')
            ->join('users as d', 'd.id', '=', 'rr.requested_by')
            ->leftjoin('drivers as dr', 'dr.user_id', '=', 'rr.requested_by')
            ->leftjoin('owners as ow', 'ow.user_id', '=', 'rr.requested_by')
            ->select(
                'rr.id',
                'rr.amount',
                'dr.id as driver_id',
                'ow.id as owner_id',
                'd.id as customer_id',
                'rr.requested_by as requested_user_id',
                'rr.type',
                DB::raw("CONCAT('/', rr.payment_receipt) as payment_receipt"),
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

    public function updateStatus(Request $request){
        $status = $request->input('status');
        $reason = $request->input('reason');
        $id     = $request->input('id');

        if (!in_array($status, ['approved', 'rejected'])) {
            return response()->json(['message' => 'Invalid status'], 400);
        }

        $recharge = DB::table('recharge_requests')->where('id', $id)->first();
        if (!$recharge) {
            return response()->json(['message' => 'Recharge request not found'], 404);
        }

        $previousStatus = $recharge->status;

        // Update recharge request record
        DB::table('recharge_requests')
            ->where('id', $id)
            ->update([
                'status'  => $status,
                'reason_for_approve_disapprove' => $reason,
                'updated_at' => now()
            ]);

        $amount = $recharge->amount;
        $transaction_id = str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);

        // DRIVER RECHARGE
        if ($recharge->type == "drivers" || $recharge->type == "driver") {

                $user = User::with('driver.driverWallet')->find($recharge->requested_by);
                if (!$user || !$user->driver) {
                    return response()->json(['message' => 'Driver not found'], 404);
                }

                $driver_wallet = $user->driver->driverWallet;
                if (!$driver_wallet) {
                    $driver_wallet = $user->driver->driverWallet()->create([
                        'amount_added'   => 0,
                        'amount_balance' => 0,
                        'amount_spent'   => 0,
                    ]);
                }

                $amount = $recharge->amount;
                $transaction_id = str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);

                // Find existing wallet history for this request
                $wallet_history = DriverWalletHistory::where('request_transaction_id', $id)->first();

                // Handle transitions
                if ($status === 'approved' && in_array($previousStatus, ['pending','rejected'])) {
                    // credit wallet
                    $driver_wallet->amount_added   += $amount;
                    $driver_wallet->amount_balance += $amount;
                    $driver_wallet->save();

                    if ($wallet_history) {
                        // update existing history
                        $wallet_history->update([
                            'is_credit' => true,
                            'remarks'   => 'Recharge Re-Approved by Admin',
                        ]);
                    } else {
                        // create new history
                        DriverWalletHistory::create([
                            'user_id'       => $user->driver->id,
                            'amount'        => $amount,
                            'transaction_id'=> $transaction_id,
                            'request_transaction_id'=> $id,
                            'remarks'       => 'Recharge Approved by Admin',
                            'is_credit'     => true,
                        ]);
                    }

                } elseif ($status === 'rejected' && $previousStatus === 'approved') {
                    // debit wallet (deduct)
                        $driver_wallet->amount_added   -= $amount;
                        $driver_wallet->amount_balance -= $amount;
                        $driver_wallet->save();

                        if ($wallet_history) {
                            // update existing history instead of delete
                            $wallet_history->update([
                                'is_credit' => false,
                                'remarks'   => 'Recharge Disapproved by Admin (Amount Deducted)',
                            ]);
                        } else {
                            DriverWalletHistory::create([
                                'user_id'       => $user->driver->id,
                                'amount'        => $amount,
                                'transaction_id'=> $transaction_id,
                                'request_transaction_id'=> $id,
                                'remarks'       => 'Recharge Disapproved by Admin (Amount Deducted)',
                                'is_credit'     => false,
                            ]);
                        }

                }

                // Send notification mail only on approval
                if ($status === 'approved') {
                    $currency = $user->countryDetail()->pluck('currency_symbol')->first();
                    if (!empty($user->email)) {
                        SendDriverWalletAmountMailNotification::dispatch(
                            $user->driver,
                            $transaction_id,
                            $currency,
                            $amount,
                            $driver_wallet
                        );
                    }
                }
        }

        // OWNER RECHARGE
        if ($recharge->type == "owners" || $recharge->type == "owner") {
            $owner = Owner::with('ownerWalletDetail')->where('user_id',$recharge->requested_by)->first();
            if (!$owner) {
                return response()->json(['message' => 'Owner not found'], 404);
            }

            $owner_wallet = $owner->ownerWalletDetail;

            if (!$owner_wallet) {
                $owner_wallet = $owner->ownerWalletDetail()->create([
                    'amount_added'   => 0,
                    'amount_balance' => 0,
                    'amount_spent'   => 0,
                ]);
            }

            $wallet_history = OwnerWalletHistory::where('request_transaction_id', $id)->first();

            if ($status === 'approved' && in_array($previousStatus, ['pending','rejected'])) {
                $owner_wallet->amount_added   += $amount;
                $owner_wallet->amount_balance += $amount;
                $owner_wallet->save();

                if ($wallet_history) {
                    $wallet_history->update([
                        'is_credit' => true,
                        'remarks'   => 'Recharge Re-Approved by Admin',
                    ]);
                } else {

                    OwnerWalletHistory::create([
                        'user_id'       => $owner->id,
                        'amount'        => $amount,
                        'transaction_id'=> $transaction_id,
                        'request_transaction_id'=> $id,
                        'remarks'       => 'Recharge Approved by Admin',
                        'is_credit'     => true,
                    ]);
                }

            } elseif ($status === 'rejected' && $previousStatus === 'approved') {
                $owner_wallet->amount_added   -= $amount;
                $owner_wallet->amount_balance -= $amount;
                $owner_wallet->save();

                if ($wallet_history) {
                    $wallet_history->update([
                        'is_credit' => false,
                        'remarks'   => 'Recharge Disapproved by Admin (Amount Deducted)',
                    ]);
                } else {
                    OwnerWalletHistory::create([
                        'user_id'       => $owner->id,
                        'amount'        => $amount,
                        'transaction_id'=> $transaction_id,
                        'request_transaction_id'=> $id,
                        'remarks'       => 'Recharge Disapproved by Admin (Amount Deducted)',
                        'is_credit'     => false,
                    ]);
                }
            }
        }

         // CUSTOMER (USER) RECHARGE
        if ($recharge->type == "customers" || $recharge->type == "user") {
            $user = User::with('userWallet')->find($recharge->requested_by);
            if (!$user) {
                return response()->json(['message' => 'Customer not found'], 404);
            }

            $user_wallet = $user->userWallet ?? $user->userWallet()->create([
                'amount_added'   => 0,
                'amount_balance' => 0,
                'amount_spent'   => 0,
            ]);

            $wallet_history = UserWalletHistory::where('request_transaction_id', $id)->first();

            if ($status === 'approved' && in_array($previousStatus, ['pending','rejected'])) {
                $user_wallet->amount_added   += $amount;
                $user_wallet->amount_balance += $amount;
                $user_wallet->save();

                $wallet_history
                    ? $wallet_history->update(['is_credit' => true, 'remarks' => 'Recharge Re-Approved by Admin'])
                    : UserWalletHistory::create([
                        'user_id'       => $user->id,
                        'amount'        => $amount,
                        'transaction_id'=> $transaction_id,
                        'request_transaction_id'=> $id,
                        'remarks'       => 'Recharge Approved by Admin',
                        'is_credit'     => true,
                    ]);

                // send notification mail
                $currency = $user->countryDetail()->pluck('currency_symbol')->first();
                SendWalletAmountMailNotification::dispatch($user, $transaction_id, $currency, $amount, $user_wallet);

            } elseif ($status === 'rejected' && $previousStatus === 'approved') {
                $user_wallet->amount_added   -= $amount;
                $user_wallet->amount_balance -= $amount;
                $user_wallet->save();

                $wallet_history
                    ? $wallet_history->update(['is_credit' => false, 'remarks' => 'Recharge Disapproved by Admin (Amount Deducted)'])
                    : UserWalletHistory::create([
                        'user_id'       => $user->id,
                        'amount'        => $amount,
                        'transaction_id'=> $transaction_id,
                        'request_transaction_id'=> $id,
                        'remarks'       => 'Recharge Disapproved by Admin (Amount Deducted)',
                        'is_credit'     => false,
                    ]);
            }
        }

        return response()->json(['message' => 'Status updated successfully']);
    }
}
