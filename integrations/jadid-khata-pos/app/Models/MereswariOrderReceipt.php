<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MereswariOrderReceipt extends Model
{
    protected $table = 'mereswari_order_receipts';

    protected $fillable = [
        'business_id',
        'connection_id',
        'mereswari_order_id',
        'vertical',
        'transaction_id',
        'status',
        'payload',
    ];

    protected $casts = [
        'business_id' => 'integer',
        'connection_id' => 'integer',
        'transaction_id' => 'integer',
        'payload' => 'array',
    ];
}
