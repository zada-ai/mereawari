<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use App\Models\Request\Request;
use App\Transformers\Requests\TripRequestTransformer;
use Illuminate\Http\JsonResponse;
use Modules\FoodDelivery\Services\FoodTripEnrichmentService;

/**
 * @group Food-Api-Driver-Trips
 *
 * Driver food trip detail with taxi trip payload plus food_delivery enrichment.
 */
class FoodTripController extends Controller
{
    /**
     * Return a food trip for the authenticated driver (assigned or unassigned).
     *
     * @urlParam requestId string required Trip/request id.
     */
    public function show(string $requestId, FoodTripEnrichmentService $enrichment): JsonResponse
    {
        $driver = auth()->user()?->driver;
        abort_unless($driver, 403, 'Driver account required');

        $request = Request::query()
            ->where('id', $requestId)
            ->where('transport_type', 'food')
            ->where(function ($query) use ($driver) {
                $query->where('driver_id', $driver->id)
                    ->orWhereNull('driver_id');
            })
            ->with(['requestPlace', 'userDetail', 'zoneType'])
            ->firstOrFail();

        $trip = fractal($request, new TripRequestTransformer)->toArray();
        $trip['food_delivery'] = $enrichment->enrich($request);

        return response()->json([
            'success' => true,
            'data' => $trip,
        ]);
    }
}
