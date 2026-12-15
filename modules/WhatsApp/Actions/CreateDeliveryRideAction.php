<?php

namespace Modules\WhatsApp\Actions;

use App\Base\Constants\Masters\PaymentType;
use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppDeliveryBookingService;
use Modules\WhatsApp\Services\WhatsAppSessionService;
use RuntimeException;
use Throwable;

class CreateDeliveryRideAction implements ConversationActionInterface
{
    public function __construct(
        protected WhatsAppDeliveryBookingService $booking,
        protected WhatsAppSessionService $sessions,
    ) {}

    public function code(): string
    {
        return 'create_delivery_ride';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $confirm = mb_strtolower(trim((string) (
            data_get($inbound, 'button_id') ?: data_get($inbound, 'text', '')
        )));

        if (in_array($confirm, ['no', 'cancel', '0'], true)) {
            return new ActionResult(
                ok: true,
                switchFlow: 'root',
                replies: ['Booking cancelled. How can I help you next?'],
            );
        }

        if (! in_array($confirm, ['yes', 'confirm', '1', 'ok'], true) && $confirm !== '') {
            if (data_get($step->action_config, 'require_yes', true)) {
                return new ActionResult(
                    ok: true,
                    nextStepKey: (string) data_get($step->action_config, 'retry_step', 'ask_confirm'),
                    replies: ['Please reply Yes to confirm or No to cancel.'],
                );
            }
        }

        try {
            $user = $this->booking->resolveOrCreateUser($session->phone, $variables['customer_name'] ?? null);
            $this->sessions->setVariable($session, 'user_id', $user->id);
            $session->update(['user_id' => $user->id]);

            $serviceType = (string) ($variables['service_type'] ?? 'normal');
            $isRental = $serviceType === 'rental';

            $dropLat = $isRental ? (float) $variables['pickup_lat'] : (float) $variables['drop_lat'];
            $dropLng = $isRental ? (float) $variables['pickup_lng'] : (float) $variables['drop_lng'];
            $dropAddress = $isRental ? (string) $variables['pickup_address'] : (string) $variables['drop_address'];

            $input = [
                'pick_lat' => (float) $variables['pickup_lat'],
                'pick_lng' => (float) $variables['pickup_lng'],
                'pick_address' => (string) $variables['pickup_address'],
                'drop_lat' => $dropLat,
                'drop_lng' => $dropLng,
                'drop_address' => $dropAddress,
                'zone_type_id' => (string) $variables['zone_type_id'],
                'goods_type_id' => $variables['goods_type_id'],
                'goods_type_quantity' => (string) ($variables['goods_type_quantity'] ?? '1'),
                'payment_opt' => (int) ($variables['payment_opt'] ?? PaymentType::CASH),
            ];

            if ($isRental) {
                $input['rental_package_id'] = (string) $variables['rental_package_id'];
            }

            if (! empty($variables['is_later'])) {
                $input['is_later'] = true;
                $input['trip_start_time'] = $variables['trip_start_time'] ?? null;
            }

            $ride = $this->booking->createRide($user, $input);

            $this->booking->bindRequestToSession($session, $ride);
            $this->sessions->log($session, 'ride_created', [
                'request_id' => $ride->id,
                'transport_type' => $ride->transport_type,
                'service_type' => $serviceType,
            ]);
            $status = $this->booking->formatRideStatus($ride);

            return ActionResult::ok($step->next_step_key, [
                "Your delivery is booked!\n\n{$status}\n\nReply status anytime to track, or cancel to cancel this delivery.",
            ], [
                'request_id' => $ride->id,
                'request_number' => $ride->request_number,
            ]);
        } catch (Throwable $e) {
            Log::channel('whatsapp')->error('CreateDeliveryRideAction failed', [
                'session_id' => $session->id,
                'variables' => $variables,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $userMessage = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'an unexpected error occurred';

            return ActionResult::fail($e->getMessage(), [
                'Sorry, I could not create the delivery: '.$userMessage.'. Reply menu to try again.',
            ]);
        }
    }
}
