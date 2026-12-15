<?php

namespace Modules\WhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConversationStep extends Model
{
    use SoftDeletes;

    protected $table = 'conversation_steps';

    protected $fillable = [
        'flow_id',
        'key',
        'type',
        'prompt',
        'template_name',
        'validation_rules',
        'next_step_key',
        'action_code',
        'action_config',
        'branches',
        'sort',
    ];

    protected $casts = [
        'validation_rules' => 'array',
        'action_config' => 'array',
        'branches' => 'array',
        'sort' => 'integer',
    ];

    public function flow(): BelongsTo
    {
        return $this->belongsTo(ConversationFlow::class, 'flow_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(ConversationStepTranslation::class, 'conversation_step_id');
    }

    /**
     * Note: relies on `translations` already being eager-loaded to avoid N+1 queries.
     */
    public function translationFor(string $language): ?ConversationStepTranslation
    {
        return $this->translations->firstWhere('language', $language);
    }
}
