<?php

namespace App\Models\Integration;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JadidKhataConnection extends Model
{
    public const VERTICALS = [
        'food_delivery' => 'Food Delivery',
        'grocery' => 'Grocery',
        'pharmacy' => 'Pharmacy',
        'ecommerce' => 'Ecommerce',
    ];

    protected $table = 'jadid_khata_connections';

    protected $fillable = [
        'name',
        'vertical',
        'store_id',
        'jk_business_id',
        'jk_location_id',
        'api_key',
        'webhook_secret',
        'jk_webhook_url',
        'is_active',
        'auto_create_categories',
        'last_synced_at',
        'meta',
    ];

    protected $hidden = [
        'webhook_secret',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'is_active' => 'boolean',
        'auto_create_categories' => 'boolean',
        'webhook_secret' => 'encrypted',
        'last_synced_at' => 'datetime',
        'meta' => 'array',
    ];

    public function idMaps(): HasMany
    {
        return $this->hasMany(JadidKhataIdMap::class, 'connection_id');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(JadidKhataSyncLog::class, 'connection_id')->latest('created_at');
    }
}
