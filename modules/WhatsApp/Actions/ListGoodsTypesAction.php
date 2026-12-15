<?php

namespace Modules\WhatsApp\Actions;

use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppDeliveryBookingService;
use RuntimeException;
use Throwable;

class ListGoodsTypesAction implements ConversationActionInterface
{
    public function __construct(
        protected WhatsAppDeliveryBookingService $booking
    ) {}

    public function code(): string
    {
        return 'list_goods_types';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        try {
            $options = $this->booking->listGoodsTypes();
        } catch (Throwable $e) {
            Log::channel('whatsapp')->error('ListGoodsTypesAction failed', [
                'session_id' => $session->id,
                'message' => $e->getMessage(),
            ]);

            $userMessage = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Sorry, something went wrong while fetching goods types.';

            return ActionResult::fail($e->getMessage(), [
                $userMessage.' Reply menu to start over.',
            ]);
        }

        if ($options === []) {
            return ActionResult::fail('No goods types', ['No goods types are configured. Reply menu to try again.']);
        }

        // Only one goods type — skip the menu and apply it directly.
        if (count($options) === 1) {
            return ActionResult::ok(
                (string) data_get($step->action_config, 'skip_to', 'ask_goods_quantity'),
                [],
                [
                    'goods_type_id' => $options[0]['id'],
                    'goods_type_name' => $options[0]['name'],
                ]
            );
        }

        $rows = [];
        $summaryLines = ['What type of goods are you sending?'];
        foreach (array_slice($options, 0, 10) as $index => $option) {
            $title = mb_substr($option['name'], 0, 24);
            $rows[] = [
                'id' => (string) $option['id'],
                'title' => $title !== '' ? $title : 'Option '.($index + 1),
                'description' => '',
            ];
            $summaryLines[] = ($index + 1).'. '.$option['name'];
        }

        return ActionResult::ok(
            $step->next_step_key ?: 'select_goods_type',
            [implode("\n", $summaryLines)."\n\nSelect a goods type from the list."],
            ['goods_type_options' => $options],
            [
                'kind' => 'list',
                'body' => 'Choose goods type',
                'button' => 'Goods types',
                'sections' => [
                    [
                        'title' => 'Goods',
                        'rows' => $rows,
                    ],
                ],
            ]
        );
    }
}
