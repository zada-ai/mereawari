<?php

namespace App\Http\Controllers\Api\V1\Home;

use App\Http\Controllers\Controller;
use App\Services\HomeHubsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Api-Home-Hubs
 *
 * Popular stores around the customer, across food, grocery and pharmacy, for the Home screen.
 */
class HomeHubsController extends Controller
{
    public function __construct(private readonly HomeHubsService $hubs)
    {
    }

    /**
     * Popular nearby stores and the shortest delivery time around the point.
     *
     * @queryParam lat number required Delivery latitude. Example: 11.0589
     * @queryParam lng number required Delivery longitude. Example: 76.9964
     * @queryParam limit integer optional How many stores (1-12). Example: 6
     */
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.HomeHubsService::MAX_LIMIT],
        ]);

        $result = $this->hubs->nearby((float) $v['lat'], (float) $v['lng'], (int) ($v['limit'] ?? 6));

        return response()->json([
            'success' => true,
            'data' => $result['hubs'],
            'meta' => [
                'nearest_eta_mins' => $result['nearest_eta_mins'],
                'services' => $result['services'],
                // Per service (food, grocery, pharmacy): the quickest and slowest delivery among its nearby stores.
                'eta_ranges' => (object) $result['eta_ranges'],
            ],
        ]);
    }
}
