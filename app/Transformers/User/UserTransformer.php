<?php

namespace App\Transformers\User;

use App\Models\User;
use App\Base\Constants\Auth\Role;
use App\Transformers\Transformer;
use App\Transformers\Access\RoleTransformer;
use App\Transformers\Requests\TripRequestTransformer;
use App\Models\Admin\Sos;
use App\Transformers\Common\SosTransformer;
use App\Transformers\User\FavouriteLocationsTransformer;
use App\Base\Constants\Setting\Settings;
use Carbon\Carbon;
use App\Models\Admin\UserDriverNotification;
use App\Transformers\Common\BannerImageTransformer;
use App\Models\Master\BannerImage;
use App\Transformers\Payment\WalletTransformer;
use App\Models\Chat;
use App\Models\Conversation;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Auth;
use App\Transformers\Payment\RewardPointsTransformer;
use Log;
use App\Models\Master\MobileAppSetting;
use App\Models\Admin\BannerImageModel;
use App\Transformers\Common\AppModuleBannerImageTransformer;

class UserTransformer extends Transformer
{
    /**
     * Resources that can be included if requested.
     *
     * @var array
     */
    protected array $availableIncludes = [
        'roles','onTripRequest','metaRequest','favouriteLocations','laterMetaRequest'
    ];
    /**
     * Resources that can be included default.
     *
     * @var array
     */
    protected array $defaultIncludes = [
        'sos','bannerImage','wallet','appModuleBannerImage'

    ];

    /**
     * A Fractal transformer.
     *
     * @return array
     */
    public function transform(User $user)
    {

        $country_dial_code =$user->countryDetail?$user->countryDetail->dial_code:'';

        $params = [
            'id' => $user->id,
            'name' => $user->name,
            'gender' => $user->gender,
            'last_name' => $user->last_name,
            'username' => $user->username,
            'email' => $user->masked_email,
            'mobile' => $user->masked_mobile_number,
            'profile_picture' => $user->profile_picture,
            'active' => $user->active,
            'email_confirmed' => $user->email_confirmed,
            'mobile_confirmed' => $user->mobile_confirmed,
            'last_known_ip' => $user->last_known_ip,
            'last_login_at' => $user->last_login_at,
            'rating' => round($user->rating, 2),
            'no_of_ratings' => $user->no_of_ratings,
            'refferal_code'=>$user->refferal_code,
            'currency_code'=>$user->countryDetail->currency_code,
            'currency_symbol'=>$user->countryDetail->currency_symbol,
            'currency_pointer'=>$user->countryDetail->currency_pointer ?? "ltr",
            'country_code'=>$user->countryDetail->code,
            //'map_key'=>get_settings('google_map_key'),
            'show_rental_ride'=>true,
            'is_delivery_app'=>false,
            'fcm_token'=>$user->fcm_token,
            'show_ride_later_feature'=>true,
            'zone_id'=>$user->zone_id,
            'declined_reason' => $user->reason,
            'authorization_code'=>$user->authorization_code,
            'enable_support_ticket_feature' =>  get_settings('enable_support_ticket_feature'),
            // 'created_at' => $user->converted_created_at->toDateTimeString(),
            // 'updated_at' => $user->converted_updated_at->toDateTimeString(),
            'android_app' =>  "ANDROID - ".get_settings('android_user'),
            'ios_app' =>  "IOS - ".get_settings('ios_user'),
            'approve' => $user->approve,
            'lang' => $user->lang,

        ];

        // $params['enable_modules_for_applications'] =  get_settings('enable_modules_for_applications');
        $params['enable_modules_for_applications'] =  '';
        $enabled_taxi = MobileAppSetting::where('transport_type', 'taxi')->where('active',true)->exists();
        $enabled_delivery = MobileAppSetting::where('transport_type', 'delivery')->where('active',true)->exists();

        if($enabled_taxi && $enabled_delivery){
            $params['enable_modules_for_applications'] =  'both';
        }elseif($enabled_taxi){
            $params['enable_modules_for_applications'] =  'taxi';
        }elseif($enabled_delivery){
            $params['enable_modules_for_applications'] =  'delivery';
        }
// dd(get_settings(Settings::SHOW_RIDE_WITHOUT_DESTINATION));
        $params['contact_us_mobile1'] =  get_settings('contact_us_mobile1');
        $params['contact_us_mobile2'] =  get_settings('contact_us_mobile2');
        $params['contact_us_link'] =  get_settings('contact_us_link');
        $params['show_wallet_money_transfer_feature_on_mobile_app'] = get_settings('shoW_wallet_money_transfer_feature_on_mobile_app');
        $params['show_wallet_add_money_feature_on_mobile_app'] = get_settings('shoW_wallet_add_money_feature_on_mobile_app');
        $params['show_bank_info_feature_on_mobile_app'] =  get_settings('show_bank_info_feature_on_mobile_app');
        $params['show_wallet_feature_on_mobile_app'] =  get_settings('show_wallet_feature_on_mobile_app');
        $params['enable_user_document_upload'] = get_settings('enable_user_document_upload');
        $params['show_only_total_amount'] = get_settings('show_only_total_amount');
        $params['contact_booking_number'] = get_settings('contact_booking_number');
        $params['enable_invoice_download'] = get_settings('enable_invoice_download'); 

        $app_for = config('app.app_for');
        if($app_for == 'delivery'){
            $params['is_delivery_app']= true;
        }


        $zone = find_zone($user->current_lat,$user->current_lng);
        $distance_unit = "";
        if($zone) {
            $distance_unit = $zone->unit == 1 ? "km" : "mi";
        }
        $params['distance_unit'] = $distance_unit;
        $show_outstationfeature = MobileAppSetting::where('active', 1)->where('service_type','outstation')->exists();
        $params['show_outstation_ride_feature'] = $show_outstationfeature ? '1' : '0';
        $params['show_taxi_outstation_ride_feature'] = get_settings('show_outstation_ride_feature');
        $params['show_delivery_outstation_ride_feature'] = get_settings('show_delivery_outstation_ride_feature');
        $params['enable_outstation_round_trip_feature'] = get_settings('enable_outstation_round_trip_feature');


        $notifications_count= UserDriverNotification::where('user_id',$user->id)
            ->where('is_read',0)->count();
        $params['notifications_count']=$notifications_count;

        $params['show_rental_ride'] = false;
        if(get_settings('show_taxi_rental_ride_feature')=='0'){
            $params['show_taxi_rental_ride'] = false;
        }else{
            $params['show_taxi_rental_ride'] = true;

        }  
        if(get_settings('show_delivery_rental_ride_feature')=='0'){
            $params['show_delivery_rental_ride'] = false;
        }else{
            $params['show_delivery_rental_ride'] = true;

        }    
        $params['show_rental_ride'] = $params['show_delivery_rental_ride'] || $params['show_taxi_rental_ride'];
        if(get_settings('show_card_payment_feature')=='0'){
            $params['show_card_payment_feature'] = false;
        }else{
            $params['show_card_payment_feature'] = true;

        }           
        
        
        if(get_settings('show_ride_later_feature')=='0'){
            $params['show_ride_later_feature'] = false;
        }

        $referral_comission = get_settings('referral_commission_amount_for_user');
        $referral_comission_string = 'Refer a friend and earn'.$user->countryDetail->currency_symbol.''.$referral_comission;
        $params['referral_comission_string'] = $referral_comission_string;

        $params['user_can_make_a_ride_after_x_miniutes'] = get_settings(Settings::USER_CAN_MAKE_A_RIDE_AFTER_X_MINIUTES);

        $params['maximum_time_for_find_drivers_for_regular_ride'] = (get_settings(Settings::MAXIMUM_TIME_FOR_FIND_DRIVERS_FOR_REGULAR_RIDE) * 60);

        $params['maximum_time_for_find_drivers_for_bitting_ride'] = (get_settings(Settings::MAXIMUM_TIME_FOR_FIND_DRIVERS_FOR_BIDDING_RIDE));


       $params['enable_pet_preference_for_user'] = (get_settings(Settings::ENABLE_PET_PREFERENCE_FOR_USER));
       $params['enable_luggage_preference_for_user'] = (get_settings(Settings::ENABLE_LUGGAGE_PREFERENCE_FOR_USER));

        $params['bidding_amount_increase_or_decrease'] = (get_settings(Settings::USER_BIDDING_AMOUNT_INCREASE_OR_DECREASE));


        $params['show_ride_without_destination'] = get_settings(Settings::SHOW_RIDE_WITHOUT_DESTINATION);

        $params['enable_country_restrict_on_map'] = (get_settings(Settings::ENABLE_COUNTRY_RESTRICT_ON_MAP));

        $params['enable_map_appearance_change_on_mobile_app'] = (get_settings(Settings::ENABLE_MAP_APPEARANCE_CHANE_ON_MOBILE_APP));

        $params['enable_multiple_ride_feature'] = get_settings(Settings::ENABLE_MULTIPLE_RIDE_FEATURE);

        $params['enable_map_show_home_screen'] = get_settings(Settings::ENABLE_MAP_SHOW_HOME_SCREEN);
        $params['map_show'] = get_map_settings('map_show');

        $params['osm_map_settings'] = [
            'enable_mapbox' => filter_var(get_map_settings('enable_mapbox') ?? false, FILTER_VALIDATE_BOOLEAN),
            'mapbox_public_key' => get_map_settings('mapbox_public_key'),
            'enable_thunderforest' => filter_var(get_map_settings('enable_thunderforest') ?? false, FILTER_VALIDATE_BOOLEAN),
            'thunderforest_api_key' => get_map_settings('thunderforest_api_key'),
            'enable_stadia' => filter_var(get_map_settings('enable_stadia') ?? false, FILTER_VALIDATE_BOOLEAN),
            'stadia_api_key' => get_map_settings('stadia_api_key'),
        ];

        // Admin-selected provider wins platform-wide; include full map_config for clients.
        $params['map_type'] = \App\Services\Maps\MapProviderFactory::activeKey();
        $params['map_config'] = app(\App\Services\Maps\MapConfigRepository::class)
            ->clientConfig()
            ->toArray();


        $params['conversation_id'] = "";
        $get_conversation_data = Conversation::where('user_id',$user->id)->where('is_closed', false)->first();
        if($get_conversation_data)
        {
            $params['conversation_id'] = $get_conversation_data->id;
        }

        if($user->is_deleted_at!=null)
        {
            $params['is_deleted_at'] = "Your Account Delete operation is Processing";
        }

        $ongoing_ride = $user->requestDetail()->where('is_cancelled', false)->where('user_rated', false)->where('is_driver_started',true)->exists();
        // $ongoing_ride = $user->requestDetail()->where('is_cancelled', false)->where('user_rated', false)->where('is_driver_started',true)->where('is_completed', false)->where('is_paid', false)->exists();

        $params['has_ongoing_ride'] = $ongoing_ride;

        $upcoming_ride = $user->requestDetail()
            ->where('is_later', 1)
            ->where('is_cancelled', false)
            ->where('is_completed', false)
            ->where('trip_start_time', '>', now())
            ->exists();

        $params['has_upcoming_ride'] = $upcoming_ride;

        $completed_ride_count = $user->requestDetail()->where('is_completed', true)->count();

        $params['completed_ride_count'] = $completed_ride_count;



        


        if($app_for=='taxi' || $app_for=='delivery')
        {
           $params['enable_modules_for_applications'] =  $app_for;
        }


        return $params;
    }

    /**
     * Include the roles of the user.
     *
     * @param User $user
     * @return \League\Fractal\Resource\Collection|\League\Fractal\Resource\NullResource
     */
    public function includeRoles(User $user)
    {
        $roles = $user->roles;

        return $roles
        ? $this->collection($roles, new RoleTransformer)
        : $this->null();
    }
    /**
     * Include the request of the user.
     *
     * @param User $user
     * @return \League\Fractal\Resource\Collection|\League\Fractal\Resource\NullResource
     */
    public function includeOnTripRequest(User $user)
    {

        $enable_multiple_rides = (get_settings(Settings::ENABLE_MULTIPLE_RIDE_FEATURE));

        if(!$enable_multiple_rides){
            $hours_ago = now()->subHours(4)->toDateTimeString();

            $request = $user->requestDetail()->where('is_cancelled', false)->where('user_rated', false)->where('driver_id', '!=', null)->where('updated_at','>',$hours_ago)->first();

            return $request
        ? $this->item($request, new TripRequestTransformer)
        : $this->null();


        }


        $request = null;

        if(request()->has('current_ride') && request()->current_ride){

            $request =$user->requestDetail()->where('is_cancelled',false)->where('id',request()->current_ride)->first();

        }

        return $request
        ? $this->item($request->fresh(), new TripRequestTransformer)
        : $this->null();
    }
    /**
    * Include the request meta of the user.
    *
    * @param User $user
    * @return \League\Fractal\Resource\Collection|\League\Fractal\Resource\NullResource
    */

    public function includeMetaRequest(User $user)
    {
    $request = $user->requestDetail()->where('is_completed', false)->where('is_cancelled', false)->where('user_rated', false)->where('driver_id', null)->where('is_later', 0)->first();

        return $request
            ? $this->item($request, new TripRequestTransformer)
            : $this->null();
    }

    /**
    * Include the request meta of the user.
    *
    * @param User $user
    * @return \League\Fractal\Resource\Collection|\League\Fractal\Resource\NullResource
    */
    public function includeLaterMetaRequest(User $user)
    {
        $current_date = Carbon::now()->format('Y-m-d H:i:s');

        $findable_duration = get_settings('minimum_time_for_search_drivers_for_schedule_ride');
        if(!$findable_duration){
            $findable_duration = 45;
        }
        $add_45_min = Carbon::now()->addMinutes((int) $findable_duration)->format('Y-m-d H:i:s');


        $request = $user->requestDetail()->where('is_completed', false)->where('is_cancelled', false)->where('user_rated', false)->where('driver_id', null)->where('is_later', 0)->where('trip_start_time', '<=', $add_45_min)
                    ->where('trip_start_time', '>', $current_date)->first();

        return $request
        ? $this->item($request, new TripRequestTransformer)
        : $this->null();
    }

     /**
    * Include the request meta of the user.
    *
    * @param User $user
    * @return \League\Fractal\Resource\Collection|\League\Fractal\Resource\NullResource
    */
    public function includeSos(User $user)
    {
        // Log::info('test');
        if(Auth::check())
        {
            $user_id = auth()->user()->id;
        }
        else{
             $user_id = Session::get('user_id');
        }
        $request = Sos::select('id', 'name', 'number', 'user_type', 'created_by')
        ->where('created_by', $user_id)
        ->orWhere('user_type', 'admin')
        ->orderBy('created_at', 'Desc')
        ->companyKey()->get();

        return $request
        ? $this->collection($request, new SosTransformer)
        : $this->null();
    }

    /**
     * Include the favourite location of the user.
     *
     * @param User $user
     * @return \League\Fractal\Resource\Collection|\League\Fractal\Resource\NullResource
     */
    public function includeFavouriteLocations(User $user)
    {
        $fav_locations = $user->favouriteLocations;

        return $fav_locations
        ? $this->collection($fav_locations, new FavouriteLocationsTransformer)
        : $this->null();
    }

    /**
     * Include the Banner image of the user.
     *
     * @param User $user
     * @return \League\Fractal\Resource\Collection|\League\Fractal\Resource\NullResource
     */
    public function includeBannerImage()
    {
        $banner_image = BannerImage::where('active', true)->get();
        $app_module_banner_image = BannerImageModel::with('appModule')->where('active', true)->get();

        $merged = $banner_image->concat($app_module_banner_image);

        return $merged->isNotEmpty()
        ? $this->collection($merged, new BannerImageTransformer)
        : $this->null();
    }

    public function includeAppModuleBannerImage()
    {
        $bannerImageModel = BannerImageModel::with('appModule')->where('active', true)->get();

        return $bannerImageModel
        ? $this->collection($bannerImageModel, new AppModuleBannerImageTransformer)
        : $this->null();
    }

    
    /**
     * Include the favourite location of the user.
     *
     * @param User $user
     * @return \League\Fractal\Resource\Collection|\League\Fractal\Resource\NullResource
     */
    public function includeWallet(User $user)
    {
        $user_wallet = $user->userWallet;

        return $user_wallet
        ? $this->item($user_wallet, new WalletTransformer)
        : $this->null();
    }
    /**
     * Include the favourite location of the user.
     *
     * @param User $user
     * @return \League\Fractal\Resource\Collection|\League\Fractal\Resource\NullResource
     */
    public function includeRewardPoints(User $user)
    {
        $reward_point = $user->rewardPoint;

        return $reward_point
        ? $this->item($reward_point, new RewardPointsTransformer)
        : $this->null();
    }



}
