<?php

namespace App\Models\Integration;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JadidKhataSyncLog extends Model
{
    public $timestamps = false;

    protected $table = 'jadid_khata_sync_logs';

    protected $fillable = [
        'connection_id',
        'direction',
        'action',
        'status',
        'processed_count',
        'failed_count',
        'summary',
        'payload_meta',
        'created_at',
    ];

    protected $casts = [
        'connection_id' => 'integer',
        'processed_count' => 'integer',
        'failed_count' => 'integer',
        'payload_meta' => 'array',
        'created_at' => 'datetime',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(JadidKhataConnection::class, 'connection_id');
    }
}
