<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class SelectVehicleAction implements ConversationActionInterface
{
    public function code(): string
    {
        return 'select_vehicle';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $options = (array) ($variables['vehicle_options'] ?? []);
        $choice = (string) (data_get($inbound, 'button_id') ?: data_get($inbound, 'text', ''));
        $choiceLower = mb_strtolower(trim($choice));

        $selected = null;
        foreach ($options as $option) {
            $id = (string) ($option['zone_type_id'] ?? '');
            $name = mb_strtolower((string) ($option['name'] ?? ''));
            if ($choice === $id || $choiceLower === $name || str_contains($name, $choiceLower)) {
                $selected = $option;
                break;
            }
        }

        // Numeric reply "1", "2"
        if (! $selected && ctype_digit($choiceLower)) {
            $idx = ((int) $choiceLower) - 1;
            $selected = $options[$idx] ?? null;
        }

        if (! $selected) {
            return new ActionResult(
                ok: true,
                nextStepKey: (string) data_get($step->action_config, 'retry_step', 'ask_vehicle'),
                replies: ['Please select a vehicle from the list, or reply with the vehicle name / number.'],
            );
        }

        $currency = (string) ($selected['currency'] ?? '');
        $total = $selected['total'] ?? 0;

        $goodsLine = $this->goodsSummaryLine($variables);

        return ActionResult::ok($step->next_step_key, [
            "Selected: {$selected['name']} — est. {$currency}{$total}",
        ], [
            'zone_type_id' => $selected['zone_type_id'],
            'vehicle_name' => $selected['name'],
            'eta_total' => $total,
            'eta_currency' => $currency,
            'confirm_summary' => "Pickup: {$variables['pickup_address']}\nDrop: {$variables['drop_address']}\nVehicle: {$selected['name']}\nEst. fare: {$currency}{$total}\nPayment: Cash{$goodsLine}",
        ]);
    }

    protected function goodsSummaryLine(array $variables): string
    {
        if (blank($variables['goods_type_name'] ?? null)) {
            return '';
        }

        $qty = $variables['goods_type_quantity'] ?? '1';

        return "\nGoods: {$variables['goods_type_name']} ({$qty})";
    }
}
