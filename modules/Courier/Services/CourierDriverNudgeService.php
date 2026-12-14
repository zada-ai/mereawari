<?php

namespace Modules\Courier\Services;

use App\Jobs\Notifications\SendPushNotification;
use App\Models\Admin\Driver;
use App\Models\Admin\Zone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPoolSkip;

/**
 * @group Courier-Service-Driver-Nudge
 *
 * Tells drivers a new pool job exists, so they do not have to wait for the app's next refresh.
 *
 * It is only a nudge: the platform keeps driver positions in Firebase, not in the database, so we
 * cannot pick "nearby" drivers here. We notify eligible, online drivers in the job's service
 * location and the app (which knows its own GPS) shows the job only if it is actually in range.
 * To avoid spamming a city, each driver gets at most one nudge per cooldown window and a job
 * nudges at most a capped number of drivers.
 */
class CourierDriverNudgeService
{
    public function __construct(
        private readonly CourierSettingsService $settings,
        private readonly CourierDriverEligibilityService $eligibility,
        private readonly CourierCodLedgerService $cod,
    ) {
    }

    /** @return int how many drivers were notified */
    public function nudge(CourierOrder $order): int
    {
        if (! $this->settings->bool('courier_push_enabled', true) || ! $order->zone_id) {
            return 0;
        }

        $serviceLocationId = Zone::query()->whereKey($order->zone_id)->value('service_location_id');
        if (! $serviceLocationId) {
            return 0;
        }

        $max = max($this->settings->int('courier_push_max_drivers', 50), 0);
        $cooldown = max($this->settings->int('courier_push_cooldown_minutes', 3), 0);
        $skipped = CourierPoolSkip::query()->where('courier_order_id', $order->id)->pluck('driver_id')->all();

        $sent = 0;

        Driver::query()
            ->with('user')
            ->where('active', 1)
            ->where('approve', 1)
            ->where('available', 1)
            ->where('accepts_courier_delivery', 1)
            ->where('service_location_id', $serviceLocationId)
            ->whereNotIn('id', $skipped)
            ->orderBy('id')
            ->limit($max * 4) // headroom: many candidates are filtered out below
            ->get()
            ->each(function (Driver $driver) use ($order, $max, $cooldown, &$sent) {
                if ($sent >= $max || ! $this->canTake($driver, $order)) {
                    return;
                }

                // Atomic: only the first caller in the window wins, so concurrent jobs cannot double-ping.
                if ($cooldown > 0 && ! Cache::add('courier:nudge:'.$driver->id, 1, now()->addMinutes($cooldown))) {
                    return;
                }

                try {
                    dispatch(new SendPushNotification(
                        $driver->user,
                        'New courier job',
                        'A parcel pickup is available near you. Open Courier jobs to see it.',
                        ['push_type' => 'courier_pool', 'courier_order_id' => (string) $order->id],
                    ));
                    $sent++;
                } catch (\Throwable $e) {
                    Log::warning('Courier nudge failed', ['driver_id' => $driver->id, 'error' => $e->getMessage()]);
                }
            });

        return $sent;
    }

    /** Only ping drivers who could actually claim it right now. */
    private function canTake(Driver $driver, CourierOrder $order): bool
    {
        if (! $driver->user || empty($driver->user->fcm_token)) {
            return false;
        }

        return $this->eligibility->isDriverEligible($driver)
            && $this->eligibility->hasCapacity($driver)
            && ! $this->eligibility->hasPassengerOnBoard($driver)
            && ! ($this->cod->involvesCash($order) && $this->cod->status($driver->id)['blocked']);
    }
}
