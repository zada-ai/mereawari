<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

class LandingSubscriber extends Model
{
    protected $table = 'landing_newsletter_subscribers';

    protected $fillable = ['email', 'locale', 'unsubscribed_at'];

    protected $casts = ['unsubscribed_at' => 'datetime'];
}
