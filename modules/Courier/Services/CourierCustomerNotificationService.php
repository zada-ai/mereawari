<?php

namespace Modules\Courier\Services;

use App\Jobs\Notifications\SendPushNotification;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Support\CourierNotificationCopy as Copy;

/**
 * @group Courier-Service-Customer-Notification
 *
 * Push notifications to the customer as their parcel moves: placed, driver assigned, picked up, delivered,
 * failed, cancelled, no driver found, the return trip, and thanks for a rating or tip.
 *
 *  - Each event is sent at most once per job (and per stop where an event repeats): `courier_customer_notifications`
 *    has a unique key, so a retry or a repeated call can never send it twice.
 *  - The wording is editable on the notification channels page (a row for the topic wins, and can switch the push
 *    off); otherwise the built-in en/es/ar/fr wording is used, in the customer's language.
 *  - One setting switches them all off (courier_customer_notifications_enabled).
 *  - Marketplace jobs are skipped (their own module notifies), as are jobs with no customer account.
 *  - Never allowed to break the thing that happened: failures are logged and swallowed.
 */
class CourierCustomerNotificationService
{
    public function __construct(private readonly CourierSettingsService $settings)
    {
    }

    public function isEnabled(): bool
    {
        return $this->settings->bool('courier_customer_notifications_enabled', true);
    }

    /**
     * @param  string  $event  one of Copy::TOPICS' keys
     * @param  string|null  $key  makes a repeating event (one per stop) unique; defaults to the event itself
     * @param  array<string, string>  $replacements  extra placeholders ({driver}, {fee})
     */
    public function notify(CourierOrder $order, string $event, ?string $key = null, array $replacements = []): void
    {
        if (! $this->isEnabled() || ! isset(Copy::TOPICS[$event])) {
            return;
        }

        // After the surrounding transaction commits, so a rolled-back change never notifies.
        DB::afterCommit(function () use ($order, $event, $key, $replacements) {
            try {
                $this->send($order->fresh(['driver']) ?? $order, $event, $key ?? $event, $replacements);
            } catch (\Throwable $e) {
                Log::warning('Courier customer push failed', ['order_id' => $order->id, 'event' => $event, 'error' => $e->getMessage()]);
            }
        });
    }

    private function send(CourierOrder $order, string $event, string $key, array $replacements): void
    {
        if (! $order->user_id || $order->source_type !== null) {
            return;
        }

        $user = User::query()->find($order->user_id);
        if (! $user || empty($user->fcm_token)) {
            return;
        }

        $copy = $this->resolveCopy($user, $event, array_merge([
            '{name}' => (string) ($user->name ?? ''),
            '{order_no}' => (string) $order->order_no,
            '{driver}' => $this->driverName($order),
            '{fee}' => '',
        ], $replacements));

        if ($copy === null) {
            return; // switched off on the notification channels page
        }

        // Once per job and event. The unique key is the guard; a duplicate means it was already sent.
        try {
            DB::table('courier_customer_notifications')->insert([
                'courier_order_id' => $order->id,
                'event' => substr($key, 0, 80),
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return;
        }

        dispatch(new SendPushNotification($user, $copy['title'], $copy['body'], [
            'push_type' => 'courier_order',
            'courier_order_id' => (string) $order->id,
            'order_id' => (string) $order->id,
            'order_no' => (string) $order->order_no,
            'status' => (string) $order->status,
            'event' => $event,
            'topic' => Copy::TOPICS[$event],
        ]));
    }

    /**
     * @param  array<string, string>  $replacements
     * @return array{title: string, body: string}|null
     */
    private function resolveCopy(User $user, string $event, array $replacements): ?array
    {
        $locale = strtolower(substr((string) ($user->lang ?: 'en'), 0, 2));
        $defaults = Copy::defaults()[$event];
        [$title, $body] = $defaults[$locale] ?? $defaults['en'];

        $channel = Schema::hasTable('notification_channels')
            ? DB::table('notification_channels')->where('topics', Copy::TOPICS[$event])->first()
            : null;

        if ($channel) {
            if ((int) $channel->push_notification !== 1) {
                return null;
            }

            $translation = DB::table('notification_channels_translations')
                ->where('notification_channel_id', $channel->id)
                ->whereIn('locale', [$locale, 'en'])
                ->orderByRaw('locale = ? desc', [$locale])
                ->first();

            // An admin's own wording wins; a blank one falls back to ours.
            $title = $this->filled($translation->push_title ?? null) ?: ($this->filled($channel->push_title) ?: $title);
            $body = $this->filled($translation->push_body ?? null) ?: ($this->filled($channel->push_body) ?: $body);
            $body = strip_tags($body);
        }

        return [
            'title' => str_replace(array_keys($replacements), array_values($replacements), $title),
            'body' => trim(preg_replace('/\s+/', ' ', str_replace(array_keys($replacements), array_values($replacements), $body)) ?? $body),
        ];
    }

    private function filled(?string $value): string|false
    {
        return ($value !== null && trim($value) !== '') ? $value : false;
    }

    /** An amount with the service area's currency symbol when it is known. */
    public function money(float $amount, ?string $zoneId): string
    {
        $symbol = '';
        try {
            $symbol = (string) (\App\Models\Admin\Zone::query()->find($zoneId)?->serviceLocation?->currency_symbol ?? '');
        } catch (\Throwable) {
            // no symbol: the bare number is still clear
        }

        return $symbol.number_format($amount, 2);
    }

    /** A first name only, with a neutral word when no driver is known. */
    private function driverName(CourierOrder $order): string
    {
        $name = trim((string) ($order->driver?->name ?? ''));

        return $name !== '' ? explode(' ', $name)[0] : 'Your driver';
    }
}
