<?php

namespace Modules\WhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationLog extends Model
{
    protected $table = 'conversation_logs';

    protected $fillable = [
        'session_id',
        'level',
        'event',
        'context',
    ];

    protected $casts = [
        'context' => 'array',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(WhatsAppSession::class, 'session_id');
    }
}
