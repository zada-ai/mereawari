<?php

namespace Modules\WhatsApp\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\WhatsApp\Models\WhatsAppSession;

class WhatsAppSessionStarted
{
    use Dispatchable, SerializesModels;

    public function __construct(public WhatsAppSession $session) {}
}
