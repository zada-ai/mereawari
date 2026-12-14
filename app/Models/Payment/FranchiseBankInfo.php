<?php

namespace App\Models\Payment;


use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use App\Models\Admin\Franchise;
use App\Models\Method;
use App\Models\Payment\BankInfo;
use App\Models\Traits\HasActive;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Base\Uuid\UuidModel;

class FranchiseBankInfo extends Model
{
    use HasActive,UuidModel;

    protected $table = 'franchise_bank_info';

    protected $fillable = [
        'franchise_id','method_id','field_id','value',
    ];

    public $includes = [
        'franchise'
    ];
    
    public function franchise(){
        return $this->belongsTo(Franchise::class, 'franchise_id','id')->withTrashed();
    }

     public function method()
    {
        return $this->belongsTo(Method::class, 'method_id', 'id');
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
        if(auth()->user()){
            $timezone = auth()->user()->timezone?:config('app.timezone');
        }else{
            $timezone = config('app.timezone');
        }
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
       if(auth()->user()){
            $timezone = auth()->user()->timezone?:config('app.timezone');
        }else{
            $timezone = config('app.timezone');
        }
        return Carbon::parse($this->updated_at)->setTimezone($timezone)->format('jS M h:i A');
    }
}
