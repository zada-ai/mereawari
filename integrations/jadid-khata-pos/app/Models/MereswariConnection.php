<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MereswariConnection extends Model
{
    protected $table = 'mereswari_connections';

    protected $fillable = [
        'business_id',
        'location_id',
        'api_base_url',
        'api_key',
        'webhook_secret',
        'is_active',
        'auto_sync_enabled',
        'last_synced_at',
        'last_status',
    ];

    protected $hidden = [
        'webhook_secret',
    ];

    protected $casts = [
        'business_id' => 'integer',
        'location_id' => 'integer',
        'is_active' => 'boolean',
        'auto_sync_enabled' => 'boolean',
        'webhook_secret' => 'encrypted',
        'last_synced_at' => 'datetime',
    ];
}
