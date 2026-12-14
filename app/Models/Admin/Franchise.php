<?php

namespace App\Models\Admin;

use App\Models\Admin\ServiceLocation;
use App\Models\User;
use App\Base\Uuid\UuidModel;
use App\Models\Traits\HasActive;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Payment\FranchiseWallet;
use App\Models\Payment\FranchiseWalletHistory;
use App\Models\Payment\FranchiseBankInfo;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Payment\WalletWithdrawalRequest;
use Carbon\Carbon;
use Nicolaslopezj\Searchable\SearchableTrait;
use App\Models\Admin\Zone;

class Franchise extends Model
{
    use HasFactory,UuidModel,SoftDeletes,SearchableTrait;

    protected $table = 'franchises';

    protected $fillable = ['id','name','user_id','city','email','password','mobile','zone_id','active','approve']; 

     protected $appends = [
        'profile_picture','zone_name','user_status',
    ];
    protected $searchable = [
        'columns' => [
            'franchises.name' => 20,
            'franchises.email'=> 20,
            'franchises.mobile'=> 20,
        ],
    ];

   
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id')->withTrashed();

    }

    public function zoneDetail()
    {
        return $this->belongsTo(Zone::class, 'zone_id', 'id');
    }


    public function getUserNameAttribute()
    {
       if ($this->user()->exists()) {
            return $this->user->name;
        }
        return null;
    }
    public function getUserStatusAttribute()
    {
       if ($this->user()->exists()) {
            return $this->user->active;
        }
        return null;
    }
    /**
    * Get Service location's name
    *
    * @return string
    */
    public function getZoneNameAttribute()
    {
       if ($this->zoneDetail()->exists()) {
            return $this->zoneDetail->name;
        }
        return null;
    }
    /**
    * Get profile picture
    *
    * @return string
    */
    public function getProfilePictureAttribute()
    {
        if (!$this->user()->exists()) {
            return null;
        }
        return $this->user->profile_picture;
    }

    /**
    * Get formated and converted timezone of user's created at.
    *
    * @param string $value
    * @return string
    */
    public function getConvertedCreatedAtAttribute()
    {
        if ($this->created_at==null||!auth()->user()) {
            return null;
        }
        $timezone = auth()->user()->timezone?:config('app.timezone');
        return Carbon::parse($this->created_at)->setTimezone($timezone)->format('jS M h:i A');
    }
    /**
    * Get formated and converted timezone of user's created at.
    *
    * @param string $value
    * @return string
    */
    public function getConvertedUpdatedAtAttribute()
    {
        if ($this->updated_at==null||!auth()->user()) {
            return null;
        }
        $timezone = auth()->user()->timezone?:config('app.timezone');
        return Carbon::parse($this->updated_at)->setTimezone($timezone)->format('jS M h:i A');
    }
     public function driver()
    {
        return $this->hasMany(Driver::class, 'franchise_owner_id', 'id')->withTrashed();
    }

    public function franchiseOwnerDocument()
    {
        return $this->hasMany(FranchiseOwnerDocument::class, 'owner_id', 'id')->orderBy('document_id');
    }

    public function franchiseWalletHistory()
    {
        return $this->hasMany(FranchiseWalletHistory::class, 'user_id', 'id');
    }

    public function franchiseWallet()
    {
        return $this->hasOne(FranchiseWallet::class, 'user_id', 'id');
    }
     public function bankInfo()
    {
        return $this->hasMany(FranchiseBankInfo::class, 'franchise_id', 'id');
    }
    
    public function withdrawalRequestsHistory()
    {
        return $this->hasMany(WalletWithdrawalRequest::class, 'franchise_id', 'id');
    }
    protected function getMobileAttribute($value) {
        if(env('APP_FOR') == 'demo'){
            $mobile_number= substr($value,0,5) . '' . "*****";
            return $mobile_number;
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
        return $this->countryDetail ? $this->countryDetail->dial_code.$this->attributes['mobile'] : $this->attributes['mobile'];
    }
    protected function getMaskedEmailAttribute() {
        return $this->attributes['email'];
    }
}
