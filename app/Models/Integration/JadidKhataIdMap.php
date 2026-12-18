<?php

namespace App\Models\Integration;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JadidKhataIdMap extends Model
{
    protected $table = 'jadid_khata_id_maps';

    protected $fillable = [
        'connection_id',
        'entity_type',
        'jk_id',
        'local_id',
        'sku',
    ];

    protected $casts = [
        'connection_id' => 'integer',
        'local_id' => 'integer',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(JadidKhataConnection::class, 'connection_id');
    }
}
