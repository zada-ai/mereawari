<?php

namespace Modules\WhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class WhatsAppMessage extends Model
{
    use SoftDeletes;

    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'session_id',
        'whatsapp_account_id',
        'direction',
        'type',
        'wamid',
        'from_phone',
        'to_phone',
        'payload',
        'status',
        'error',
        'is_agent',
        'agent_id',
    ];

    protected $casts = [
        'payload' => 'array',
        'is_agent' => 'boolean',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(WhatsAppSession::class, 'session_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }
}
