<?php

namespace Modules\WhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WhatsAppTemplate extends Model
{
    use SoftDeletes;

    protected $table = 'whatsapp_templates';

    protected $fillable = [
        'name',
        'language',
        'category',
        'event_key',
        'body',
        'components',
        'status',
    ];

    protected $casts = [
        'components' => 'array',
    ];
}
