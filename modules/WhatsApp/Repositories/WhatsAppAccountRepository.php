<?php

namespace Modules\WhatsApp\Repositories;

use Modules\WhatsApp\Models\WhatsAppAccount;

class WhatsAppAccountRepository
{
    public function active(): ?WhatsAppAccount
    {
        return WhatsAppAccount::query()
            ->where('is_active', true)
            ->latest('id')
            ->first();
    }

    public function firstOrNewDefault(): WhatsAppAccount
    {
        return WhatsAppAccount::query()->latest('id')->first()
            ?? new WhatsAppAccount(['name' => 'Default', 'mode' => 'test']);
    }
}
