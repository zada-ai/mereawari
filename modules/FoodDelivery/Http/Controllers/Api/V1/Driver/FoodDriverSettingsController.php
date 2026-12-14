<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use App\Models\Admin\Driver;
use App\Models\Request\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Modules\FoodDelivery\Services\FoodDriverProfileEnrichment;
use Modules\FoodDelivery\Services\FoodTripEnrichmentService;

/**
 * @group Food-Api-Driver-Settings
 *
 * Driver food-delivery preference and eligibility settings.
 */
class FoodDriverSettingsController extends Controller
{
    /**
     * Return food-delivery profile enrichment plus accepts_food_delivery flag.
     */
    public function show(FoodDriverProfileEnrichment $enrichment): JsonResponse
    {
        $driver = $this->resolveDriver();

        return response()->json([
            'success' => true,
            'data' => array_merge(
                $enrichment->forDriver($driver),
                ['accepts_food_delivery' => (bool) $driver->accepts_food_delivery],
            ),
        ]);
    }

    /**
     * Toggle whether the driver accepts food delivery jobs.
     *
     * @bodyParam accepts_food_delivery boolean required Enable or disable food delivery acceptance.
     */
    public function toggleAcceptFoodDelivery(HttpRequest $request): JsonResponse
    {
        $validated = $request->validate([
            'accepts_food_delivery' => ['required', 'boolean'],
        ]);

        $driver = $this->resolveDriver();
        $enrichment = app(FoodDriverProfileEnrichment::class);

        if ($validated['accepts_food_delivery'] && ! $enrichment->forDriver($driver)['food_delivery_eligible']) {
            return response()->json([
                'success' => false,
                'message' => 'Your vehicle type is not eligible for food delivery.',
            ], 422);
        }

        $driver->update(['accepts_food_delivery' => $validated['accepts_food_delivery']]);

        return response()->json([
            'success' => true,
            'data' => $enrichment->forDriver($driver->fresh()),
        ]);
    }

    /** Resolve the authenticated user's driver model or abort 403. */
    private function resolveDriver(): Driver
    {
        $user = auth()->user();
        abort_unless($user && $user->driver, 403, 'Driver account required');

        return $user->driver;
    }
}
