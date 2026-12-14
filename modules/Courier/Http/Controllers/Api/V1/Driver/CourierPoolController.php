<?php

namespace Modules\Courier\Http\Controllers\Api\V1\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Support\CourierJobPresenter;

/**
 * @group Courier-Api-Driver-Pool
 *
 * Nearby claimable courier jobs.
 */
class CourierPoolController extends CourierApiController
{
    /**
     * @queryParam latitude number required Driver's current latitude.
     * @queryParam longitude number required Driver's current longitude.
     */
    public function index(Request $request, CourierPoolService $pool): JsonResponse
    {
        $v = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return $this->attempt(fn () => $pool
            ->poolFor($this->driver(), (float) $v['latitude'], (float) $v['longitude'])
            ->map(fn ($order) => CourierJobPresenter::card($order))
            ->all());
    }

    public function claim(string $id, CourierPoolService $pool): JsonResponse
    {
        return $this->attempt(fn () => CourierJobPresenter::detail($pool->claim($this->driver(), $id)));
    }

    public function skip(string $id, CourierPoolService $pool): JsonResponse
    {
        return $this->attempt(function () use ($id, $pool) {
            $pool->skip($this->driver(), $id);

            return ['skipped' => true];
        });
    }
}
