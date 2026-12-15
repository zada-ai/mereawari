<?php

namespace Modules\WhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationStepTranslation extends Model
{
    protected $table = 'conversation_step_translations';

    protected $fillable = [
        'conversation_step_id',
        'language',
        'prompt',
        'error_message',
        'buttons',
    ];

    protected $casts = [
        'buttons' => 'array',
    ];

    public function step(): BelongsTo
    {
        return $this->belongsTo(ConversationStep::class, 'conversation_step_id');
    }
}
