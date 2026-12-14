<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use App\Models\Request\Request;
use App\Transformers\Requests\TripRequestTransformer;
use Illuminate\Http\JsonResponse;
use Modules\Pharmacy\Services\PharmacyTripEnrichmentService;

/**
 * @group Pharmacy-Api-Driver-Trips
 *
 * Driver pharmacy trip detail with taxi trip payload plus pharmacy_delivery enrichment.
 */
class PharmacyTripController extends Controller
{
    public function show(string $requestId, PharmacyTripEnrichmentService $enrichment): JsonResponse
    {
        $driver = auth()->user()?->driver;
        abort_unless($driver, 403, 'Driver account required');

        $request = Request::query()
            ->where('id', $requestId)
            ->where('transport_type', 'pharmacy')
            ->where(function ($query) use ($driver) {
                $query->where('driver_id', $driver->id)->orWhereNull('driver_id');
            })
            ->with(['requestPlace', 'userDetail', 'zoneType'])
            ->firstOrFail();

        $trip = fractal($request, new TripRequestTransformer)->toArray();
        $trip['pharmacy_delivery'] = $enrichment->enrich($request);

        return response()->json(['success' => true, 'data' => $trip]);
    }
}
