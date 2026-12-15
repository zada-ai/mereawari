<?php

namespace Modules\WhatsApp\Actions;

use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppDeliveryBookingService;
use Throwable;

class ListDeliveryServicesAction implements ConversationActionInterface
{
    /**
     * @var array<string, array{title: string, description: string}>
     */
    protected array $labels = [
        'normal' => ['title' => 'Delivery Now', 'description' => 'Point-to-point goods delivery'],
        'rental' => ['title' => 'Rental', 'description' => 'Hourly/package based delivery'],
    ];

    public function __construct(
        protected WhatsAppDeliveryBookingService $booking
    ) {}

    public function code(): string
    {
        return 'list_delivery_services';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        try {
            $serviceTypes = $this->booking->activeDeliveryServiceTypes();
        } catch (Throwable $e) {
            Log::channel('whatsapp')->error('ListDeliveryServicesAction failed', [
                'session_id' => $session->id,
                'message' => $e->getMessage(),
            ]);

            $serviceTypes = ['normal'];
        }

        if (count($serviceTypes) === 1) {
            return ActionResult::ok(
                (string) data_get($step->action_config, 'route_step', 'route_service'),
                [],
                ['service_type' => $serviceTypes[0]]
            );
        }

        $rows = [];
        foreach ($serviceTypes as $serviceType) {
            $label = $this->labels[$serviceType] ?? ['title' => ucfirst($serviceType), 'description' => ''];
            $rows[] = [
                'id' => $serviceType,
                'title' => $label['title'],
                'description' => $label['description'],
            ];
        }

        return ActionResult::ok(
            $step->next_step_key ?: 'select_service',
            ['Which delivery service would you like?'],
            [],
            [
                'kind' => 'list',
                'body' => 'Choose a delivery service',
                'button' => 'Services',
                'sections' => [
                    [
                        'title' => 'Delivery',
                        'rows' => $rows,
                    ],
                ],
            ]
        );
    }
}
