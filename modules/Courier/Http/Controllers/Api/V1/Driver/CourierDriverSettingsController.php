<?php

namespace Modules\Courier\Http\Controllers\Api\V1\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Courier\Services\CourierDriverEligibilityService;
use Modules\Courier\Services\CourierSettingsService;

/**
 * @group Courier-Api-Driver-Settings
 *
 * Driver courier opt-in and eligibility.
 */
class CourierDriverSettingsController extends CourierApiController
{
    public function show(CourierDriverEligibilityService $eligibility, CourierSettingsService $settings): JsonResponse
    {
        return $this->attempt(fn () => $this->payload($eligibility, $settings));
    }

    /** The reasons a driver can give when a stop cannot be completed, in their language. */
    public function failureReasons(): JsonResponse
    {
        return $this->attempt(fn () => ['reasons' => app(\Modules\Courier\Services\CourierCancellationReasonService::class)->driverPayloads()]);
    }

    /** @bodyParam accepts_courier_delivery boolean required Enable or disable courier jobs. */
    public function toggle(Request $request, CourierDriverEligibilityService $eligibility, CourierSettingsService $settings): JsonResponse
    {
        $v = $request->validate(['accepts_courier_delivery' => ['required', 'boolean']]);
        $this->driver()->update(['accepts_courier_delivery' => $v['accepts_courier_delivery']]);

        return $this->attempt(fn () => $this->payload($eligibility, $settings));
    }

    private function payload(CourierDriverEligibilityService $eligibility, CourierSettingsService $settings): array
    {
        $driver = $this->driver()->fresh();

        return [
            'accepts_courier_delivery' => (bool) $driver->accepts_courier_delivery,
            'is_eligible' => $eligibility->isDriverEligible($driver),
            'active_jobs' => $eligibility->activeJobCount($driver),
            'max_active_jobs' => $settings->maxActiveJobsPerDriver(),
        ];
    }
}
