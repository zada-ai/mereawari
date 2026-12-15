<?php

namespace Modules\WhatsApp\Repositories;

use Modules\WhatsApp\Models\WhatsAppMessage;

class WhatsAppMessageRepository
{
    public function findByWamid(string $wamid): ?WhatsAppMessage
    {
        return WhatsAppMessage::query()->where('wamid', $wamid)->first();
    }

    public function create(array $attributes): WhatsAppMessage
    {
        return WhatsAppMessage::query()->create($attributes);
    }
}
