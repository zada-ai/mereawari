<?php

namespace Modules\WhatsApp\Services;

use App\Models\Request\Request as RideRequest;
use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\Jobs\SendWhatsAppMessageJob;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Models\WhatsAppTemplate;
use Throwable;

/**
 * Sends WhatsApp updates for ride lifecycle events to the rider's phone.
 */
class WhatsAppRideNotifier
{
    public function __construct(
        protected WhatsAppTaxiBookingService $booking,
        protected WhatsAppSessionService $sessions,
        protected ConversationEngine $engine,
    ) {}

    public function notify(RideRequest $ride, string $event, ?string $message = null): void
    {
        if ((int) get_settings(config('whatsapp.setting_key', 'whatsapp-addon')) !== 1) {
            return;
        }

        if ($ride->transport_type && ! in_array($ride->transport_type, ['taxi', 'delivery', 'both'], true)) {
            return;
        }

        $account = WhatsAppAccount::query()->where('is_active', true)->latest('id')->first();
        if (! $account) {
            return;
        }

        $recipient = $this->resolveRecipient($ride);
        if ($recipient === null) {
            return;
        }

        $ride->loadMissing(['driverDetail', 'userDetail', 'requestBill', 'requestPlace', 'zoneType.vehicleType']);

        $withinWindow = $this->isWithinSessionWindow($recipient['session']);

        if ($withinWindow) {
            $body = $message ?: $this->defaultMessage($ride, $event);
            if (trim($body) === '') {
                return;
            }

            SendWhatsAppMessageJob::dispatch($account->id, $recipient['session_id'], 'text', [
                'body' => $body,
                'to' => $recipient['phone'],
            ]);

            Log::channel('whatsapp')->info('Ride WhatsApp notify queued', [
                'request_id' => $ride->id,
                'event' => $event,
                'session_id' => $recipient['session_id'],
                'phone' => $recipient['phone'],
            ]);

            if ($event === 'completed' && $recipient['session_id']) {
                $this->triggerRatingFlow($account, $recipient['session_id'], $ride);
            }

            return;
        }

        // Outside the 24-hour customer service window — Meta rejects plain text/interactive
        // sends here (error 131047). Only a pre-approved template can reach the customer.
        $this->notifyViaTemplate($account, $recipient, $ride, $event);
    }

    /**
     * True once the customer has messaged within the last 24 hours — Meta's "customer service
     * window" during which free-form text/interactive messages are allowed. No session at all
     * (ride booked outside WhatsApp) is treated as outside the window, conservatively.
     */
    protected function isWithinSessionWindow(?WhatsAppSession $session): bool
    {
        return $session !== null
            && $session->last_message_at !== null
            && $session->last_message_at->gt(now()->subHours(24));
    }

    /**
     * @param  array{phone: string, session_id: ?int, session: ?WhatsAppSession}  $recipient
     */
    protected function notifyViaTemplate(WhatsAppAccount $account, array $recipient, RideRequest $ride, string $event): void
    {
        $language = $recipient['session']?->language ?: config('whatsapp.session.default_language', 'en');

        $template = WhatsAppTemplate::query()
                ->where('event_key', $event)
                ->where('status', 'approved')
                ->where('language', $language)
                ->first()
            ?? WhatsAppTemplate::query()
                ->where('event_key', $event)
                ->where('status', 'approved')
                ->first();

        if (! $template) {
            Log::channel('whatsapp')->warning('No approved WhatsApp template for out-of-window notification — skipped', [
                'request_id' => $ride->id,
                'event' => $event,
                'phone' => $recipient['phone'],
            ]);

            return;
        }

        SendWhatsAppMessageJob::dispatch($account->id, $recipient['session_id'], 'template', [
            'name' => $template->name,
            'language' => $template->language,
            'components' => $this->templateComponents($ride, $event),
            'to' => $recipient['phone'],
        ]);

        Log::channel('whatsapp')->info('Ride WhatsApp template notify queued', [
            'request_id' => $ride->id,
            'event' => $event,
            'template' => $template->name,
            'session_id' => $recipient['session_id'],
            'phone' => $recipient['phone'],
        ]);
    }

    /**
     * Fixed 3-variable convention every event_key-tagged template must be authored with in Meta
     * Business Manager: {{1}} ride number, {{2}} driver name (or "-"), {{3}} track/invoice link.
     * Documented in docs/whatsapp/TEMPLATES.md.
     *
     * @return list<array<string, mixed>>
     */
    protected function templateComponents(RideRequest $ride, string $event): array
    {
        $number = (string) ($ride->request_number ?? $ride->id);
        $driver = $ride->driverDetail?->name ?: '-';
        $link = $event === 'invoice' || $event === 'payment_received' || $event === 'completed'
            ? $this->booking->invoiceUrl($ride)
            : $this->booking->trackUrl($ride);

        return [
            [
                'type' => 'body',
                'parameters' => array_map(
                    fn (string $value) => ['type' => 'text', 'text' => $value],
                    [$number, $driver, $link]
                ),
            ],
        ];
    }

    /**
     * Switches the customer's session into the `rating` flow and immediately emits its first
     * prompt, as a follow-up to the completion message queued above. No-op if the `rating` flow
     * isn't seeded/active, or the session has since moved on to a new booking.
     */
    protected function triggerRatingFlow(WhatsAppAccount $account, int $sessionId, RideRequest $ride): void
    {
        $session = WhatsAppSession::query()->find($sessionId);
        if (! $session) {
            return;
        }

        try {
            $session = $this->sessions->setFlow($session, 'rating');
            $this->sessions->setVariable($session, 'request_id', $ride->id);
            $this->sessions->setVariable($session, 'driver_name', $ride->driverDetail?->name);
            $this->engine->resumeCurrentStep($account, $session);
        } catch (Throwable $e) {
            Log::channel('whatsapp')->warning('Could not start rating flow', [
                'request_id' => $ride->id,
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{phone: string, session_id: ?int, session: ?WhatsAppSession}|null
     */
    protected function resolveRecipient(RideRequest $ride): ?array
    {
        $session = $this->findSessionForRide($ride);
        if ($session) {
            return [
                'phone' => $session->phone,
                'session_id' => $session->id,
                'session' => $session,
            ];
        }

        $phone = $this->normalizePhone((string) ($ride->userDetail?->mobile ?? ''));
        if ($phone === '') {
            return null;
        }

        return [
            'phone' => $phone,
            'session_id' => null,
            'session' => null,
        ];
    }

    protected function findSessionForRide(RideRequest $ride): ?WhatsAppSession
    {
        $byMeta = WhatsAppSession::query()
            ->where(function ($q) use ($ride) {
                $q->where('meta->active_request_id', $ride->id);
            })
            ->latest('id')
            ->first();

        if ($byMeta) {
            return $byMeta;
        }

        if ($ride->user_id) {
            $byUser = WhatsAppSession::query()
                ->where('user_id', $ride->user_id)
                ->latest('id')
                ->first();

            if ($byUser) {
                return $byUser;
            }
        }

        $mobile = $this->normalizePhone((string) ($ride->userDetail?->mobile ?? ''));
        if ($mobile === '') {
            return null;
        }

        return WhatsAppSession::query()
            ->where('phone', $mobile)
            ->latest('id')
            ->first();
    }

    protected function normalizePhone(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }

    protected function defaultMessage(RideRequest $ride, string $event): string
    {
        $number = $ride->request_number ?? $ride->id;
        $driver = $ride->driverDetail?->name;
        $trackUrl = $this->booking->trackUrl($ride);

        return match ($event) {
            'accepted' => "Driver accepted your ride {$number}"
                .($driver ? " — {$driver}" : '')
                .".\nTrack live: {$trackUrl}\nReply status for details.",
            'driver_started' => "Your driver is on the way for ride {$number}.\nTrack live: {$trackUrl}",
            'arrived' => "Your driver has arrived for ride {$number}.\nTrack live: {$trackUrl}",
            'trip_started' => $this->formatTripStartedMessage($ride, $number, $trackUrl),
            'completed' => $this->formatCompletedMessage($ride),
            'invoice' => $this->booking->formatInvoiceMessage($ride),
            'payment_received' => $this->formatPaymentReceivedMessage($ride),
            'cancelled_by_driver' => "Your ride {$number} was cancelled by the driver. Reply menu to book again.",
            'cancelled_by_user' => "Your ride {$number} has been cancelled. Reply menu to book again.",
            'no_driver' => "Sorry, no drivers are available for ride {$number} right now. Reply menu to try again.",
            default => "Ride {$number} update: {$event}",
        };
    }

    /**
     * For delivery rides with both drop-OTP settings enabled, DriverTripStartedController
     * regenerates `ride_otp` right before this event fires — it becomes the drop-off/unloading
     * code (distinct from the pickup/loading OTP the customer already has from booking). The
     * customer never sees this unless we tell them; the app surfaces it live on-screen, but a
     * WhatsApp customer only gets what's in this message.
     */
    protected function formatTripStartedMessage(RideRequest $ride, $number, string $trackUrl): string
    {
        $message = "Your trip {$number} has started. Have a safe ride!\nTrack live: {$trackUrl}";

        $showDropOtp = $ride->transport_type === 'delivery'
            && get_settings('show_delivery_ride_drop_otp_feature') == '1'
            && get_settings('show_delivery_ride_pick_otp_feature') == '1';

        if ($showDropOtp && $ride->ride_otp) {
            $message .= "\n\nDelivery OTP: {$ride->ride_otp}\nShare this code with the driver when your package is delivered.";
        }

        return $message;
    }

    protected function formatCompletedMessage(RideRequest $ride): string
    {
        $number = $ride->request_number ?? $ride->id;
        $summary = $this->booking->formatRideStatus($ride);
        $invoice = $this->booking->formatInvoiceMessage($ride);

        return "Trip {$number} is complete. Thank you!\n\n{$summary}\n\n{$invoice}";
    }

    protected function formatPaymentReceivedMessage(RideRequest $ride): string
    {
        $number = $ride->request_number ?? $ride->id;
        $total = $ride->requestBill?->total_amount;
        $symbol = $ride->requested_currency_symbol ?? '';
        $amount = $total !== null ? $symbol.$total : '—';

        return "Payment received for ride {$number}: {$amount}.";
    }
}
