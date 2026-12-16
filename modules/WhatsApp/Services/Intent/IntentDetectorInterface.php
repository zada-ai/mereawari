<?php

namespace Modules\WhatsApp\Services\Intent;

interface IntentDetectorInterface
{
    /**
     * @return string|null Intent code (taxi|delivery) or null if unknown
     */
    public function detect(string $text): ?string;
}
