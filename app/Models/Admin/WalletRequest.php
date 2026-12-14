<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Traits\HasActive;


class WalletRequest extends Model
{
    use HasActive;
    protected $table = 'wallet_requests';

    protected $guarded = ['id'];


    public function franchiser()
    {
        return $this->belongsTo('App\Models\Admin\Owner', 'franchise_id', 'id');
    }

  

}
