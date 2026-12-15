<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\LocationSessionService;

/**
 * @group Food-Api-Location
 *
 * Persist and read the customer's food delivery location session.
 */
class LocationController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * LocationController constructor.
     *
     * @param LocationSessionService $locationSession
     */
    public function __construct(
        private readonly LocationSessionService $locationSession
    ) {}

    /**
     * Save the customer's delivery location for subsequent food API calls.
     *
     * @bodyParam lat number required Latitude (-90 to 90). Example: 13.0827
     * @bodyParam lng number required Longitude (-180 to 180). Example: 80.2707
     * @bodyParam address string optional Human-readable address. Max 500 chars.
     * @bodyParam place_id string optional Maps place id. Max 255 chars.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'string', 'max:500'],
            'place_id' => ['nullable', 'string', 'max:255'],
        ]);

        $location = $this->locationSession->save($validated);

        return $this->success($location, [], 201);
    }

    /**
     * Return the saved delivery location, or 404 if none is set.
     */
    public function show(): JsonResponse
    {
        $location = $this->locationSession->get();

        if ($location === null) {
            return response()->json([
                'success' => false,
                'message' => 'No delivery location saved.',
            ], 404);
        }

        return $this->success($location);
    }
}
