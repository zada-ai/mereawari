<?php

namespace Modules\Grocery\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use App\Models\Request\Request;
use App\Transformers\Requests\TripRequestTransformer;
use Illuminate\Http\JsonResponse;
use Modules\Grocery\Services\GroceryTripEnrichmentService;

/**
 * @group Grocery-Api-Driver-Trips
 *
 * Driver grocery trip detail with taxi trip payload plus grocery_delivery enrichment.
 */
class GroceryTripController extends Controller
{
    public function show(string $requestId, GroceryTripEnrichmentService $enrichment): JsonResponse
    {
        $driver = auth()->user()?->driver;
        abort_unless($driver, 403, 'Driver account required');

        $request = Request::query()
            ->where('id', $requestId)
            ->where('transport_type', 'grocery')
            ->where(function ($query) use ($driver) {
                $query->where('driver_id', $driver->id)->orWhereNull('driver_id');
            })
            ->with(['requestPlace', 'userDetail', 'zoneType'])
            ->firstOrFail();

        $trip = fractal($request, new TripRequestTransformer)->toArray();
        $trip['grocery_delivery'] = $enrichment->enrich($request);

        return response()->json(['success' => true, 'data' => $trip]);
    }
}
