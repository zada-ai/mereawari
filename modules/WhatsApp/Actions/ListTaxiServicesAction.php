<?php

namespace Modules\WhatsApp\Actions;

use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppTaxiBookingService;
use Throwable;

class ListTaxiServicesAction implements ConversationActionInterface
{
    /**
     * @var array<string, array{title: string, description: string}>
     */
    protected array $labels = [
        'normal' => ['title' => 'Ride Now', 'description' => 'Instant point-to-point ride'],
        'rental' => ['title' => 'Rental', 'description' => 'Hourly/package based ride'],
    ];

    public function __construct(
        protected WhatsAppTaxiBookingService $booking
    ) {}

    public function code(): string
    {
        return 'list_taxi_services';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        try {
            $serviceTypes = $this->booking->activeTaxiServiceTypes();
        } catch (Throwable $e) {
            Log::channel('whatsapp')->error('ListTaxiServicesAction failed', [
                'session_id' => $session->id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $serviceTypes = ['normal'];
        }

        // Only one service available — skip the menu and route straight to it.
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
            ['Which taxi service would you like?'],
            [],
            [
                'kind' => 'list',
                'body' => 'Choose a taxi service',
                'button' => 'Services',
                'sections' => [
                    [
                        'title' => 'Taxi',
                        'rows' => $rows,
                    ],
                ],
            ]
        );
    }
}
