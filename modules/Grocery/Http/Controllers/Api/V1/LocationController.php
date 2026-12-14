<?php

namespace Modules\Grocery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Services\LocationSessionService;

/**
 * @group Grocery-Api-Location
 *
 * Persist and read the customer's grocery delivery location session.
 */
class LocationController extends Controller
{
    use FormatsGroceryApiResponse;

    public function __construct(private readonly LocationSessionService $locationSession)
    {
    }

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

    public function show(): JsonResponse
    {
        $location = $this->locationSession->get();

        if ($location === null) {
            return response()->json(['success' => false, 'message' => 'No delivery location saved.'], 404);
        }

        return $this->success($location);
    }
}
