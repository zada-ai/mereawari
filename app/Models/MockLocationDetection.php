<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MockLocationDetection extends Model
{
    protected $fillable = [
        'driver_id',
        'user_id',
        'count',
    ];

    public function driver()
    {
        return $this->belongsTo(\App\Models\Admin\Driver::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
