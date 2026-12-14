<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\ResolvesCustomerZone;
use Modules\Ecommerce\Services\EcommerceLocationService;

/**
 * @group Ecommerce-Api-Location
 *
 * Save / read the customer's delivery location and say whether sellers serve it.
 */
class LocationController extends Controller
{
    use FormatsEcommerceApiResponse;
    use ResolvesCustomerZone;

    public function __construct(private readonly EcommerceLocationService $locations)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $saved = $this->locations->save($validated);
        $zoneId = $this->locations->zoneId($saved);

        return $this->success($saved + ['zone_id' => $zoneId, 'serviceable' => $zoneId !== null], [], 201);
    }

    public function show(Request $request): JsonResponse
    {
        $zone = $this->customerZone($request);
        if ($zone['location'] === null) {
            return response()->json(['success' => false, 'message' => 'No delivery location saved.'], 404);
        }

        return $this->success($zone['location'] + ['zone_id' => $zone['zone_id'], 'serviceable' => $zone['serviceable']]);
    }
}
