<?php

namespace Modules\WhatsApp\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WhatsAppSession extends Model
{
    use SoftDeletes;

    protected $table = 'whatsapp_sessions';

    protected $fillable = [
        'whatsapp_account_id',
        'phone',
        'user_id',
        'language',
        'status',
        'current_flow_id',
        'current_step_id',
        'started_at',
        'ended_at',
        'last_message_at',
        'meta',
        'handoff_agent_id',
        'handoff_started_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'last_message_at' => 'datetime',
        'meta' => 'array',
        'handoff_started_at' => 'datetime',
    ];

    public function handoffAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handoff_agent_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function flow(): BelongsTo
    {
        return $this->belongsTo(ConversationFlow::class, 'current_flow_id');
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(ConversationStep::class, 'current_step_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class, 'session_id');
    }

    public function variables(): HasMany
    {
        return $this->hasMany(ConversationVariable::class, 'session_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ConversationLog::class, 'session_id');
    }
}
