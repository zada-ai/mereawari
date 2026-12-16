<?php

namespace Modules\WhatsApp\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\WhatsApp\Models\WhatsAppMessage;

class WhatsAppMessageSent
{
    use Dispatchable, SerializesModels;

    public function __construct(public WhatsAppMessage $message) {}
}
