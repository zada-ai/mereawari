<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

class LandingApplication extends Model
{
    public const TYPES = ['vendor', 'rider'];

    public const STATUSES = ['new', 'contacted', 'approved', 'rejected'];

    protected $table = 'landing_applications';

    protected $fillable = [
        'type', 'name', 'phone', 'email', 'city', 'business', 'module', 'message',
        'status', 'notes', 'locale', 'ip',
    ];
}
