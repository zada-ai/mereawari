<?php

namespace Modules\WhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConversationFlow extends Model
{
    use SoftDeletes;

    protected $table = 'conversation_flows';

    protected $fillable = [
        'code',
        'name',
        'is_active',
        'version',
        'description',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'version' => 'integer',
    ];

    public function steps(): HasMany
    {
        return $this->hasMany(ConversationStep::class, 'flow_id')->orderBy('sort');
    }
}
