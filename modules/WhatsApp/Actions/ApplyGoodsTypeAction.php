<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class ApplyGoodsTypeAction implements ConversationActionInterface
{
    public function code(): string
    {
        return 'apply_goods_type';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $options = (array) ($variables['goods_type_options'] ?? []);
        $choice = (string) (data_get($inbound, 'button_id') ?: data_get($inbound, 'text', ''));
        $choiceLower = mb_strtolower(trim($choice));

        $selected = null;
        foreach ($options as $option) {
            $id = (string) ($option['id'] ?? '');
            $name = mb_strtolower((string) ($option['name'] ?? ''));
            if ($choice === $id || $choiceLower === $name || str_contains($name, $choiceLower)) {
                $selected = $option;
                break;
            }
        }

        if (! $selected && ctype_digit($choiceLower)) {
            $idx = ((int) $choiceLower) - 1;
            $selected = $options[$idx] ?? null;
        }

        if (! $selected) {
            return new ActionResult(
                ok: true,
                nextStepKey: (string) data_get($step->action_config, 'retry_step', 'ask_goods_type'),
                replies: ['Please select a goods type from the list, or reply with the name / number.'],
            );
        }

        return ActionResult::ok($step->next_step_key ?: 'ask_goods_quantity', [
            "Goods type: {$selected['name']}",
        ], [
            'goods_type_id' => $selected['id'],
            'goods_type_name' => $selected['name'],
        ]);
    }
}
