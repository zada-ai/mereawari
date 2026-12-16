<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

interface ConversationActionInterface
{
    public function code(): string;

    /**
     * @param  array<string, mixed>  $inbound
     * @param  array<string, mixed>  $variables
     */
    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult;
}
