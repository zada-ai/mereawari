<?php

namespace Modules\WhatsApp\Actions;

use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppTaxiBookingService;
use RuntimeException;
use Throwable;

class ListRentalPackagesAction implements ConversationActionInterface
{
    public function __construct(
        protected WhatsAppTaxiBookingService $booking
    ) {}

    public function code(): string
    {
        return 'list_rental_packages';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        try {
            $options = $this->booking->listRentalPackages(
                (float) $variables['pickup_lat'],
                (float) $variables['pickup_lng'],
            );
        } catch (Throwable $e) {
            Log::channel('whatsapp')->error('ListRentalPackagesAction failed', [
                'session_id' => $session->id,
                'variables' => $variables,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $userMessage = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Sorry, something went wrong while fetching rental packages.';

            return ActionResult::fail($e->getMessage(), [
                $userMessage.' Reply menu to start over.',
            ]);
        }

        $rows = [];
        $summaryLines = ['Available rental packages:'];
        foreach (array_slice($options, 0, 10) as $index => $option) {
            $title = mb_substr("{$option['package_name']} - {$option['vehicle_name']}", 0, 24);
            $desc = mb_substr(($option['currency'] ?: '').$option['fare_amount'], 0, 72);
            $rows[] = [
                'id' => "{$option['package_type_id']}:{$option['zone_type_id']}",
                'title' => $title !== '' ? $title : 'Option '.($index + 1),
                'description' => $desc,
            ];
            $summaryLines[] = ($index + 1).". {$option['package_name']} ({$option['vehicle_name']}) — ".($option['currency'] ?: '').$option['fare_amount'];
        }

        return ActionResult::ok(
            $step->next_step_key ?: 'select_package',
            [implode("\n", $summaryLines)."\n\nSelect a package from the list."],
            ['rental_options' => $options],
            [
                'kind' => 'list',
                'body' => 'Choose a rental package',
                'button' => 'Packages',
                'sections' => [
                    [
                        'title' => 'Rental',
                        'rows' => $rows,
                    ],
                ],
            ]
        );
    }
}
