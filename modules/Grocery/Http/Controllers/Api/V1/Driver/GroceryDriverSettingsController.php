<?php

namespace Modules\Grocery\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use App\Models\Admin\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Modules\Grocery\Services\GroceryDriverProfileEnrichment;

/**
 * @group Grocery-Api-Driver-Settings
 *
 * Driver grocery-delivery preference and eligibility settings.
 */
class GroceryDriverSettingsController extends Controller
{
    public function show(GroceryDriverProfileEnrichment $enrichment): JsonResponse
    {
        $driver = $this->resolveDriver();

        return response()->json([
            'success' => true,
            'data' => array_merge($enrichment->forDriver($driver), ['accepts_grocery_delivery' => (bool) $driver->accepts_grocery_delivery]),
        ]);
    }

    /**
     * @bodyParam accepts_grocery_delivery boolean required Enable or disable grocery delivery acceptance.
     */
    public function toggleAcceptGroceryDelivery(HttpRequest $request): JsonResponse
    {
        $validated = $request->validate(['accepts_grocery_delivery' => ['required', 'boolean']]);

        $driver = $this->resolveDriver();
        $driver->update(['accepts_grocery_delivery' => $validated['accepts_grocery_delivery']]);

        return response()->json([
            'success' => true,
            'data' => app(GroceryDriverProfileEnrichment::class)->forDriver($driver->fresh()),
        ]);
    }

    private function resolveDriver(): Driver
    {
        $user = auth()->user();
        abort_unless($user && $user->driver, 403, 'Driver account required');

        return $user->driver;
    }
}
