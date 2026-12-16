<?php

namespace App\Models\Admin;

use App\Base\Uuid\UuidModel;
use App\Models\Traits\HasActive;
use App\Models\User;
use App\Models\Admin\Fleet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Nicolaslopezj\Searchable\SearchableTrait;
use App\Models\Payment\OwnerWallet;
use App\Models\Payment\OwnerWalletHistory;
use Carbon\Carbon;

class Owner extends Model
{
    use HasActive,UuidModel,SoftDeletes,SearchableTrait;

     protected $table = 'owners';

    protected $fillable = [
        'driver_owner_id','package','total_withdraw_amount','owner_type','can_edit_approve','owner_wallet','wallet_amount','tax_identification','no_of_vehicle','referal_code','share',
        'user_id','service_location_id','company_name','owner_name','name','surname','mobile','phone','email','password','address','postal_code','city','expiry_date','no_of_vehicles','tax_number','bank_name','ifsc','account_no','active','approve','transport_type'
    ];

    protected $appends = [
        'area_name','mobile_number','converted_deleted_at',
    ];

    public function drivers()
    {
        return $this->hasMany(Driver::class, 'owner_id');
    }

    public function driverOwners()
    {
        return $this->hasMany(Driver::class, 'driver_owner_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id')->withTrashed();
    }

    public function ownerDocument()
    {
        return $this->hasMany(OwnerDocument::class, 'owner_id', 'id')->orderBy('document_id');
    }

    public function area(){
        return $this->belongsTo(ServiceLocation::class,'service_location_id','id')->withTrashed();
    }

    public function serviceLocation()
    {
        return $this->belongsTo(ServiceLocation::class, 'service_location_id', 'id')->withTrashed();
    }
    public function fleetDetail()
    {
        return $this->hasMany(Fleet::class, 'owner_id', 'user_id')->withTrashed();
    }
    public function driverDetail()
    {
        return $this->hasMany(Driver::class, 'owner_id', 'id');
    }
    public function bankInfoDetail()
    {
        return $this->hasMany(OwnerBankInfo::class, 'owner_id', 'id');
    }

    /**
     * Searchable rules.
     *
     * @var array
     */
    protected $searchable = [
        /**
         * Columns and their priority in search results.
         * Columns with higher values are more important.
         * Columns with equal values have equal importance.
         *
         * @var array
         */
        'columns' => [
            'owners.company_name' => 20,
            'owners.owner_name' => 20,
            'owners.name' => 20,
            'owners.email' => 20,
            'owners.mobile' => 20,
        ],
    ];

    public function ownerWalletDetail()
    {
        return $this->hasOne(OwnerWallet::class, 'user_id', 'id');
    }

    public function ownerWalletHistoryDetail()
    {
        return $this->hasMany(OwnerWalletHistory::class, 'user_id', 'id');
    }
    public function getAreaNameAttribute()
    {
        return $this->area ? $this->area->name : null;
    }

    public function getMobileNumberAttribute() {
        return $this->user ? $this->user->mobile_number: $this->mobile;
    }
    /**
    * Get formated and converted timezone of user's created at.
    *
    * @param string $value
    * @return string
    */
    public function getConvertedDeletedAtAttribute()
    {
        
        $user=  User::where('id',$this->user_id)->first();
        return $user ? $user->converted_deleted_at: null;
    }

    public function getMobileAttribute($value) {
        if(env('APP_FOR') == 'demo'){
            $mobile_number= substr($value,0,5) . '' . "*****";
            return $mobile_number;
            // return 9999999999;
        }else{
            return $value;
        }
    }

    public function getEmailAttribute($value) {
        if(env('APP_FOR') == 'demo'){
            return 'test@test.com';
        }else{
            return $value;
        }
    }

    protected function getMaskedMobileNumberAttribute() {
        return $this->user ? $this->user->masked_mobile_number: $this->attributes['mobile'];
    }
    protected function getMaskedEmailAttribute() {
        return $this->attributes['email'];
    }

    public static function evaluateReferralRewardForDriver(int $driverId): void
    {
        try {
            $driver = Driver::find($driverId);
            if (!$driver || !$driver->driver_owner_id) {
                return;
            }
            $franchiser = self::find($driver->driver_owner_id);
            if (!$franchiser) {
                return;
            }

            $config = Setting::franchiserReferralConfig();
            $enabled = ($config['enable_franchiser_referral_earnings'] ?? '0') === '1';
            if (!$enabled) {
                return;
            }

            $requiredRides = (int) ($config['franchiser_referral_condition_driver_ride_count'] ?? 0);
            $rewardAmount  = (float) ($config['referral_commission_amount_for_franchiser'] ?? 0);
            if ($requiredRides <= 0 || $rewardAmount <= 0) {
                return;
            }

            $completed = \App\Models\Request\Request::completedCountForDriver($driver->id);
            if ($completed !== $requiredRides) {
                return;
            }
            if (FranchiseEarning::hasReferralRewardFor($franchiser->id, $driver->id)) {
                return;
            }

            $earning = FranchiseEarning::awardReferral($franchiser, $driver, $rewardAmount, $requiredRides);

            \Illuminate\Support\Facades\Log::info('Franchiser Referral Reward Created & Added to Wallet', [
                'franchiser_id' => $franchiser->id,
                'driver_id' => $driver->id,
                'amount' => $rewardAmount,
                'completed_rides' => $completed,
                'new_wallet_balance' => $franchiser->fresh()->owner_wallet,
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Error in Owner::evaluateReferralRewardForDriver: ' . $e->getMessage());
        }
    }
}
