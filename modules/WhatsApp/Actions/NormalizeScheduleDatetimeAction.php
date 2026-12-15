<?php

namespace Modules\WhatsApp\Actions;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Throwable;

class NormalizeScheduleDatetimeAction implements ConversationActionInterface
{
    /**
     * Tried in order against the (lightly normalized) raw input. Covers the
     * documented format plus the variations real users type in practice
     * (slashes instead of dashes, trailing seconds, 12-hour AM/PM).
     *
     * @var list<string>
     */
    protected array $formats = [
        'd-m-Y H:i',
        'd-m-Y H:i:s',
        'd-m-y H:i',
        'd-m-Y h:i A',
        'd-m-Y h:iA',
    ];

    public function code(): string
    {
        return 'normalize_schedule_datetime';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $raw = trim((string) ($variables['schedule_datetime_raw'] ?? ''));
        $retry = (string) data_get($step->action_config, 'retry_step', 'ask_schedule_datetime');
        $formatHint = 'Please use the format DD-MM-YYYY HH:mm, e.g. 25-12-2026 15:00.';

        $timezone = $this->resolveTimezone(
            (float) ($variables['pickup_lat'] ?? 0),
            (float) ($variables['pickup_lng'] ?? 0),
            $session,
        );

        $lastError = null;
        $scheduled = $this->parseDateTime($raw, $timezone, $lastError);

        if (! $scheduled) {
            Log::channel('whatsapp')->info('NormalizeScheduleDatetimeAction: unparseable input', [
                'session_id' => $session->id,
                'raw' => $raw,
                'timezone' => $timezone,
                'last_error' => $lastError,
            ]);

            return ActionResult::ok($retry, [$formatHint]);
        }

        if ($scheduled->isPast()) {
            return ActionResult::ok($retry, [
                "That date/time isn't valid or is in the past. {$formatHint}",
            ]);
        }

        // Same lead time the app's own scheduled-ride cron uses before it starts
        // searching for a driver (assign_drivers:for_schedule_rides), so a
        // WhatsApp-scheduled ride is never immediately treated as overdue.
        $minLeadMinutes = (int) (get_settings('minimum_time_for_search_drivers_for_schedule_ride') ?: 45);
        if (Carbon::now($timezone)->addMinutes($minLeadMinutes)->greaterThan($scheduled)) {
            return ActionResult::ok($retry, [
                "Please choose a time at least {$minLeadMinutes} minutes from now. {$formatHint}",
            ]);
        }

        try {
            $tripStartTimeUtc = $scheduled->clone()->setTimezone('UTC')->toDateTimeString();
        } catch (Throwable $e) {
            Log::channel('whatsapp')->error('NormalizeScheduleDatetimeAction failed', [
                'session_id' => $session->id,
                'message' => $e->getMessage(),
            ]);

            return ActionResult::ok($retry, [$formatHint]);
        }

        $summary = trim((string) ($variables['confirm_summary'] ?? ''));

        return ActionResult::ok($step->next_step_key ?: 'ask_confirm', [
            "Scheduled for: {$scheduled->format('d M Y, h:i A')}",
        ], [
            'is_later' => true,
            'trip_start_time' => $tripStartTimeUtc,
            'confirm_summary' => $summary."\nWhen: Scheduled for ".$scheduled->format('d M Y, h:i A'),
        ]);
    }

    protected function parseDateTime(string $raw, string $timezone, ?string &$lastError = null): ?Carbon
    {
        // Normalize whitespace (incl. non-breaking spaces from mobile keyboards),
        // commas, and slashes before attempting the strict formats above —
        // Carbon::createFromFormat() rejects any byte that doesn't match exactly.
        $normalized = str_replace(["\xc2\xa0", ','], ' ', $raw);
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;
        $normalized = trim($normalized);
        $normalized = str_replace('/', '-', $normalized);
        $normalized = rtrim($normalized, '.');

        if ($normalized === '') {
            $lastError = 'empty input';

            return null;
        }

        foreach ($this->formats as $format) {
            $candidate = str_contains($format, 'A') ? mb_strtoupper($normalized) : $normalized;

            try {
                $parsed = Carbon::createFromFormat($format, $candidate, $timezone);
                if ($parsed instanceof Carbon) {
                    return $parsed;
                }
            } catch (Throwable $e) {
                $lastError = $e->getMessage();

                continue;
            }
        }

        return null;
    }

    /**
     * Resolves the pickup zone's service-location timezone, but only if it's
     * a value PHP actually recognizes (`service_locations.timezone` can hold
     * garbage like "India Standard Time" or "5.5" from admin data entry — if
     * we blindly pass that to Carbon, every format attempt below throws
     * regardless of how well-formatted the customer's input is). Falls back
     * to the app's default timezone otherwise.
     */
    protected function resolveTimezone(float $pickupLat, float $pickupLng, WhatsAppSession $session): string
    {
        $default = (string) config('app.timezone', 'UTC');

        $zone = find_zone($pickupLat, $pickupLng);
        $candidate = $zone?->serviceLocation?->timezone;

        if (! $candidate) {
            return $default;
        }

        try {
            new \DateTimeZone($candidate);

            return $candidate;
        } catch (Throwable $e) {
            Log::channel('whatsapp')->warning('NormalizeScheduleDatetimeAction: invalid service_location timezone, falling back', [
                'session_id' => $session->id,
                'service_location_timezone' => $candidate,
                'fallback' => $default,
            ]);

            return $default;
        }
    }
}
