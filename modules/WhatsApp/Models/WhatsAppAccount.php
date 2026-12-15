<?php

namespace Modules\WhatsApp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WhatsAppAccount extends Model
{
    use SoftDeletes;

    protected $table = 'whatsapp_accounts';

    protected $fillable = [
        'name',
        'business_account_id',
        'phone_number_id',
        'display_phone_number',
        'access_token',
        'app_secret',
        'verify_token',
        'mode',
        'is_active',
        'meta',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'app_secret' => 'encrypted',
        'verify_token' => 'encrypted',
        'is_active' => 'boolean',
        'meta' => 'array',
    ];

    protected $hidden = [
        'access_token',
        'app_secret',
        'verify_token',
    ];

    public function sessions(): HasMany
    {
        return $this->hasMany(WhatsAppSession::class, 'whatsapp_account_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class, 'whatsapp_account_id');
    }
}
