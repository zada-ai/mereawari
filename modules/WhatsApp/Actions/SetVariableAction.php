<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class SetVariableAction implements ConversationActionInterface
{
    public function code(): string
    {
        return 'set_variable';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $key = (string) data_get($step->action_config, 'key', 'value');
        $from = (string) data_get($step->action_config, 'from', 'text');
        $value = data_get($inbound, $from, data_get($step->action_config, 'value'));

        return ActionResult::ok($step->next_step_key, [], [$key => $value]);
    }
}
