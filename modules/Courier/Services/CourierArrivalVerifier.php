<?php

namespace Modules\Courier\Services;

use Modules\Courier\Models\CourierStop;

/**
 * @group Courier-Service-Arrival-Verifier
 *
 * Decides whether a driver's "I've arrived" tap is believable, from the position their phone sent.
 *
 * It judges; it never blocks by itself (the caller decides what an unverified arrival costs). The
 * checks, in order: a position was sent; it is not flagged as a mock/fake location; its reported
 * accuracy is good enough to mean anything; and it is within the arrival radius of the stop (the
 * radius is widened by the phone's own stated error, up to a small cap, because GPS is imprecise).
 *
 * This raises the cost of faking an arrival (a driver must be near the stop, or run a spoofing tool
 * the phone does not flag); it cannot make faking impossible.
 */
class CourierArrivalVerifier
{
    public function __construct(
        private readonly CourierSettingsService $settings,
        private readonly CourierQuoteService $geo,
    ) {
    }

    /**
     * @return array{verified: bool, distance_m: ?int, check: ?string} `check` is why it failed, null when verified
     */
    public function verify(CourierStop $stop, ?float $lat, ?float $lng, ?float $accuracyM = null, bool $mocked = false): array
    {
        if ($lat === null || $lng === null) {
            return ['verified' => false, 'distance_m' => null, 'check' => 'no_location'];
        }

        $distance = (int) round($this->geo->haversineKm($lat, $lng, (float) $stop->latitude, (float) $stop->longitude) * 1000);

        if ($mocked) {
            return ['verified' => false, 'distance_m' => $distance, 'check' => 'mocked'];
        }

        if ($accuracyM !== null && $accuracyM > $this->settings->arrivalMaxAccuracyM()) {
            return ['verified' => false, 'distance_m' => $distance, 'check' => 'inaccurate'];
        }

        $allowed = $this->settings->arrivalRadiusM() + min(max($accuracyM ?? 0, 0), 50);

        return $distance <= $allowed
            ? ['verified' => true, 'distance_m' => $distance, 'check' => null]
            : ['verified' => false, 'distance_m' => $distance, 'check' => 'too_far'];
    }
}
