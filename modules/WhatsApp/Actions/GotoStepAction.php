<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class GotoStepAction implements ConversationActionInterface
{
    public function code(): string
    {
        return 'goto';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $target = (string) data_get($step->action_config, 'step', $step->next_step_key);

        return ActionResult::ok($target ?: null);
    }
}
