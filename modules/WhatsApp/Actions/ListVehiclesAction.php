<?php

namespace Modules\WhatsApp\Actions;

use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppTaxiBookingService;
use RuntimeException;
use Throwable;

class ListVehiclesAction implements ConversationActionInterface
{
    public function __construct(
        protected WhatsAppTaxiBookingService $booking
    ) {}

    public function code(): string
    {
        return 'list_vehicles';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        try {
            $options = $this->booking->listVehicleOptions(
                (float) $variables['pickup_lat'],
                (float) $variables['pickup_lng'],
                (float) $variables['drop_lat'],
                (float) $variables['drop_lng'],
            );
        } catch (Throwable $e) {
            Log::channel('whatsapp')->error('ListVehiclesAction failed', [
                'session_id' => $session->id,
                'variables' => $variables,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $userMessage = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Sorry, something went wrong while fetching vehicle options.';

            return ActionResult::fail($e->getMessage(), [
                $userMessage.' Reply menu to start over.',
            ]);
        }

        if ($options === []) {
            return ActionResult::fail('No vehicles', ['No vehicles available. Reply menu to try again.']);
        }

        $rows = [];
        $summaryLines = ['Available vehicles:'];
        foreach (array_slice($options, 0, 10) as $index => $option) {
            $title = mb_substr($option['name'], 0, 24);
            $subtitle = $this->formatVehicleSubtitle($option);
            $desc = mb_substr($subtitle, 0, 72);
            $rows[] = [
                'id' => (string) $option['zone_type_id'],
                'title' => $title !== '' ? $title : 'Option '.($index + 1),
                'description' => $desc,
            ];
            $summaryLines[] = ($index + 1).'. '.$option['name'].' — '.$subtitle;
        }

        return ActionResult::ok(
            $step->next_step_key ?: 'ask_vehicle',
            [implode("\n", $summaryLines)."\n\nSelect a vehicle from the list (or reply with the vehicle name)."],
            ['vehicle_options' => $options],
            [
                'kind' => 'list',
                'body' => 'Choose your vehicle type',
                'button' => 'Vehicles',
                'sections' => [
                    [
                        'title' => 'Taxi',
                        'rows' => $rows,
                    ],
                ],
            ]
        );
    }

    /**
     * @param  array{total: float, currency?: string, distance?: mixed, distance_unit?: string, time?: mixed}  $option
     */
    protected function formatVehicleSubtitle(array $option): string
    {
        $parts = [($option['currency'] ?: '').$option['total']];

        if (filled($option['distance'] ?? null)) {
            $distance = is_numeric($option['distance'])
                ? rtrim(rtrim(number_format((float) $option['distance'], 1, '.', ''), '0'), '.')
                : (string) $option['distance'];
            $parts[] = "{$distance} ".($option['distance_unit'] ?? 'KM');
        }

        if (filled($option['time'] ?? null)) {
            $parts[] = $option['time'].' min';
        }

        return implode(' · ', $parts);
    }
}
