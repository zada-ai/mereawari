<?php

namespace Modules\Courier\Http\Controllers\Api\V1\Driver;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Courier\Models\CourierStop;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Support\CourierJobPresenter;

/**
 * @group Courier-Api-Driver-Stops
 *
 * Arrive at, complete (with proof) or fail a stop.
 */
class CourierStopController extends CourierApiController
{
    /**
     * @bodyParam latitude number The phone's position when tapping "I've arrived".
     * @bodyParam longitude number
     * @bodyParam accuracy number Reported accuracy in metres.
     * @bodyParam is_mocked boolean Whether the phone flags the position as a mock/fake location.
     */
    public function arrive(Request $request, int $stopId, CourierStopService $stops): JsonResponse
    {
        $v = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'is_mocked' => ['nullable', 'boolean'],
        ]);

        return $this->attempt(fn () => $this->stopPayload($stops->arrive(
            $this->driver(),
            $stopId,
            isset($v['latitude']) ? (float) $v['latitude'] : null,
            isset($v['longitude']) ? (float) $v['longitude'] : null,
            isset($v['accuracy']) ? (float) $v['accuracy'] : null,
            (bool) ($v['is_mocked'] ?? false),
        )));
    }

    /**
     * @bodyParam photo file Delivery photo (required when the job requires photo proof).
     * @bodyParam signature file Recipient signature image (required when the job requires it).
     * @bodyParam otp string Delivery code from the recipient (required when the job requires it).
     * @bodyParam latitude number Capture location.
     * @bodyParam longitude number Capture location.
     */
    public function complete(Request $request, int $stopId, CourierStopService $stops): JsonResponse
    {
        $request->validate([
            'photo' => ['nullable', 'image', 'max:8192'],
            'signature' => ['nullable', 'image', 'max:4096'],
            'otp' => ['nullable', 'string', 'max:10'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $meta = ['latitude' => $request->input('latitude'), 'longitude' => $request->input('longitude')];
        $proofs = [];

        foreach (['photo', 'signature'] as $kind) {
            if ($request->hasFile($kind)) {
                $proofs[] = ['type' => $kind, 'file_path' => $request->file($kind)->store('courier/proofs', config('filesystems.default'))] + $meta;
            }
        }
        if ($request->filled('otp')) {
            $proofs[] = ['type' => 'otp', 'value' => $request->input('otp')] + $meta;
        }

        return $this->attempt(fn () => $this->stopPayload($stops->complete($this->driver(), $stopId, $proofs)));
    }

    /**
     * @bodyParam reason_code string required Why the stop failed (e.g. recipient_unavailable, wrong_address).
     * @bodyParam note string Optional detail.
     */
    public function fail(Request $request, int $stopId, CourierStopService $stops): JsonResponse
    {
        $v = $request->validate(['reason_code' => ['required', 'string', 'max:64'], 'note' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(fn () => $this->stopPayload($stops->fail($this->driver(), $stopId, $v['reason_code'], $v['note'] ?? null)));
    }

    private function stopPayload(CourierStop $stop): array
    {
        return [
            'stop' => CourierJobPresenter::stop($stop, $stop->order),
            'job_status' => $stop->order->status,
        ];
    }
}
