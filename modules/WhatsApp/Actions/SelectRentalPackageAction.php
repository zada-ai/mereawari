<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class SelectRentalPackageAction implements ConversationActionInterface
{
    public function code(): string
    {
        return 'select_rental_package';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $options = (array) ($variables['rental_options'] ?? []);
        $choice = (string) (data_get($inbound, 'button_id') ?: data_get($inbound, 'text', ''));

        $selected = null;
        foreach ($options as $option) {
            $id = "{$option['package_type_id']}:{$option['zone_type_id']}";
            if ($choice === $id) {
                $selected = $option;
                break;
            }
        }

        // Numeric reply "1", "2"
        if (! $selected && ctype_digit(trim($choice))) {
            $idx = ((int) trim($choice)) - 1;
            $selected = $options[$idx] ?? null;
        }

        if (! $selected) {
            return new ActionResult(
                ok: true,
                nextStepKey: (string) data_get($step->action_config, 'retry_step', 'list_packages'),
                replies: ['Please select a rental package from the list.'],
            );
        }

        $currency = (string) ($selected['currency'] ?? '');
        $total = $selected['fare_amount'] ?? 0;

        $goodsLine = $this->goodsSummaryLine($variables);

        return ActionResult::ok($step->next_step_key, [
            "Selected: {$selected['package_name']} — {$selected['vehicle_name']} — est. {$currency}{$total}",
        ], [
            'zone_type_id' => $selected['zone_type_id'],
            'rental_package_id' => $selected['package_type_id'],
            'vehicle_name' => $selected['vehicle_name'],
            'eta_total' => $total,
            'eta_currency' => $currency,
            'confirm_summary' => "Pickup: {$variables['pickup_address']}\nPackage: {$selected['package_name']}\nVehicle: {$selected['vehicle_name']}\nEst. fare: {$currency}{$total}\nPayment: Cash{$goodsLine}",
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
