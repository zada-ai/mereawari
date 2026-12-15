<?php

namespace Modules\Courier\Services;

use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierStop;
use Modules\Courier\Support\CourierCustomerPresenter;

/**
 * @group Courier-Service-Tracking
 *
 * The public, no-login view of a job: only its status timeline. Never addresses, phone numbers,
 * delivery codes, money or the driver's contact details; a link holder learns where the job is
 * in its life and nothing else.
 */
class CourierTrackingService
{
    public function __construct(private readonly CourierSettingsService $settings)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->bool('courier_public_tracking_enabled', true);
    }

    public function urlFor(CourierOrder $order): ?string
    {
        // Nothing to follow until an online payment has gone through.
        return ($this->enabled() && $order->tracking_token && $order->status !== 'pending_payment') ? url('/track/'.$order->tracking_token) : null;
    }

    /** The job behind a link, or null when the link is unknown, switched off, or has expired. */
    public function find(string $token): ?CourierOrder
    {
        if (! $this->enabled() || strlen($token) < 20) {
            return null;
        }

        $order = CourierOrder::query()->with(['stops', 'driver'])->where('tracking_token', $token)->first();

        return ($order && $order->status !== 'pending_payment' && ! $this->expired($order)) ? $order : null;
    }

    /** A closed job can be viewed for a while (the recipient may check back), then the link goes quiet. */
    public function expired(CourierOrder $order): bool
    {
        $days = $this->settings->int('courier_tracking_expiry_days', 7);
        if ($days <= 0 || $order->statusEnum()->isTerminal() === false) {
            return false;
        }

        $ended = $order->cancelled_at ?? $order->settled_at ?? $order->updated_at;

        return $ended !== null && $ended->lt(now()->subDays($days));
    }

    /**
     * Look a job up from what a person knows: its number and a phone number on it (the customer's,
     * or the pickup or drop-off contact). Both must match; a miss says nothing about which was wrong.
     */
    public function lookup(string $orderNo, string $phone): ?CourierOrder
    {
        $wanted = $this->digits($phone);
        // Eight digits at least: a shorter fragment would be too easy to guess.
        if (strlen($wanted) < 8 || ! $this->enabled()) {
            return null;
        }

        $order = CourierOrder::query()->with(['stops', 'user:id,mobile'])
            ->where('order_no', strtoupper(trim($orderNo)))->first();
        if (! $order || $this->expired($order)) {
            return null;
        }

        $numbers = $order->stops->map(fn (CourierStop $s) => $s->contact_mobile)->push($order->user?->mobile)->filter();
        foreach ($numbers as $number) {
            if ($this->sameNumber($wanted, $this->digits((string) $number))) {
                return $order;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function payload(CourierOrder $order): array
    {
        $order->loadMissing(['stops', 'driver']);
        $dropoffs = $order->stops->where('type', 'dropoff');
        $showDriver = $order->driver && in_array($order->status, ['assigned', 'in_progress', 'completed'], true);

        return [
            'order_no' => $order->order_no,
            'stage' => CourierCustomerPresenter::stage($order->status),
            'is_active' => ! $order->statusEnum()->isTerminal(),
            'timeline' => CourierCustomerPresenter::timeline($order),
            'dropoffs_total' => $dropoffs->count(),
            'dropoffs_done' => $dropoffs->where('status', 'completed')->count(),
            // A first name only: enough to recognise who is coming, nothing to contact or trace.
            // Parcels sent back to the sender after a failed delivery: returning | returned | failed.
            'return_state' => ($job = $order->returnJobs()->latest()->first()) ? CourierCustomerPresenter::returnState($job) : null,
            'driver_first_name' => $showDriver ? (explode(' ', trim((string) $order->driver->name))[0] ?: null) : null,
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];
    }

    private function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    /** Country codes and trunk zeros differ between how people type a number, so compare the last 8 digits. */
    private function sameNumber(string $a, string $b): bool
    {
        if (strlen($b) < 6) {
            return false;
        }
        $n = min(8, strlen($a), strlen($b));

        return substr($a, -$n) === substr($b, -$n);
    }
}
