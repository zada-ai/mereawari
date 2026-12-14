<?php

namespace Modules\Courier\Services;

/**
 * @group Courier-Service-Settings
 *
 * Typed reads of courier admin settings with config fallbacks.
 */
class CourierSettingsService
{
    public function float(string $key, float $default): float
    {
        $value = get_settings($key);

        return ($value === null || $value === '') ? $default : (float) $value;
    }

    public function int(string $key, int $default): int
    {
        return (int) round($this->float($key, (float) $default));
    }

    public function bool(string $key, bool $default): bool
    {
        $value = get_settings($key);

        return ($value === null || $value === '') ? $default : (int) $value === 1;
    }

    public function tipsEnabled(): bool
    {
        return $this->bool('courier_tips_enabled', true);
    }

    /** Quick-pick tip amounts for the app ("10,20,50"). */
    public function tipPresets(): array
    {
        $raw = (string) (get_settings('courier_tip_presets') ?? '10,20,50');

        return array_values(array_unique(array_filter(
            array_map(fn ($v) => round((float) trim($v), 2), explode(',', $raw)),
            fn ($v) => $v > 0
        )));
    }

    /** 0 = no cap. */
    public function tipMaxAmount(): float
    {
        return max($this->float('courier_tip_max_amount', 1000), 0);
    }

    public function poolRadiusKm(): float
    {
        return max($this->float('courier_pool_radius_km', (float) config('courier.pool.default_radius_km', 5)), 0.5);
    }

    public function poolMaxRadiusKm(): float
    {
        return max($this->float('courier_pool_max_radius_km', (float) config('courier.pool.max_radius_km', 20)), $this->poolRadiusKm());
    }

    public function poolExpiryMinutes(): int
    {
        return max($this->int('courier_pool_expiry_minutes', (int) config('courier.pool.expiry_minutes', 15)), 1);
    }

    /** soft: record only. strict: refuse an arrival that is not at the stop. */
    public function arrivalIsStrict(): bool
    {
        return (string) get_settings('courier_arrival_enforcement') === 'strict';
    }

    /** How close (metres) counts as "at the stop". */
    public function arrivalRadiusM(): int
    {
        return max($this->int('courier_arrival_radius_m', 150), 10);
    }

    /** A position this imprecise (metres) is too unreliable to verify anything. */
    public function arrivalMaxAccuracyM(): int
    {
        return max($this->int('courier_arrival_max_accuracy_m', 200), 20);
    }

    /** Hours the sender's goods cash is held before being paid out. */
    public function codPayoutHoldHours(): int
    {
        return max($this->int('courier_cod_payout_hold_hours', 24), 0);
    }

    /** km added to a job's radius each time it widens; 0 turns widening off. */
    public function poolRadiusStepKm(): float
    {
        return max($this->float('courier_pool_radius_step_km', 5), 0);
    }

    public function poolWidenAfterMinutes(): int
    {
        return max($this->int('courier_pool_widen_after_minutes', 5), 1);
    }

    public function maxActiveJobsPerDriver(): int
    {
        return max($this->int('courier_max_active_jobs_per_driver', (int) config('courier.max_active_jobs_per_driver', 5)), 1);
    }

    /** @return array{photo: bool, otp: bool, signature: bool} */
    public function defaultPodRequirements(): array
    {
        return [
            'photo' => $this->bool('courier_default_pod_photo', true),
            'otp' => $this->bool('courier_default_pod_otp', false),
            'signature' => $this->bool('courier_default_pod_signature', false),
        ];
    }
}
