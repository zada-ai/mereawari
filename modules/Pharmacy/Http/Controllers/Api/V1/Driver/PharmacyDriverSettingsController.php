<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use App\Models\Admin\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Modules\Pharmacy\Services\PharmacyDriverProfileEnrichment;

/**
 * @group Pharmacy-Api-Driver-Settings
 *
 * Driver pharmacy-delivery preference and eligibility settings.
 */
class PharmacyDriverSettingsController extends Controller
{
    public function show(PharmacyDriverProfileEnrichment $enrichment): JsonResponse
    {
        $driver = $this->resolveDriver();

        return response()->json([
            'success' => true,
            'data' => array_merge($enrichment->forDriver($driver), ['accepts_pharmacy_delivery' => (bool) $driver->accepts_pharmacy_delivery]),
        ]);
    }

    /**
     * @bodyParam accepts_pharmacy_delivery boolean required Enable or disable pharmacy delivery acceptance.
     */
    public function toggleAcceptPharmacyDelivery(HttpRequest $request): JsonResponse
    {
        $validated = $request->validate(['accepts_pharmacy_delivery' => ['required', 'boolean']]);

        $driver = $this->resolveDriver();
        $driver->update(['accepts_pharmacy_delivery' => $validated['accepts_pharmacy_delivery']]);

        return response()->json([
            'success' => true,
            'data' => app(PharmacyDriverProfileEnrichment::class)->forDriver($driver->fresh()),
        ]);
    }

    private function resolveDriver(): Driver
    {
        $user = auth()->user();
        abort_unless($user && $user->driver, 403, 'Driver account required');

        return $user->driver;
    }
}
