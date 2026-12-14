<?php

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Services\UnifiedCustomerOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Api-Orders-History
 *
 * Unified customer order history across Food/Grocery/Pharmacy/Ecommerce (and Courier when asked for) — one
 * chronologically merged, paginated list instead of three separate
 * per-vertical endpoints.
 */
class OrderHistoryController extends Controller
{
    public function __construct(private readonly UnifiedCustomerOrderService $orders)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $result = $this->orders->paginateForUser(
            $request->user(),
            $request->integer('page', 1),
            $request->integer('per_page', 15),
            // New app builds ask for parcel jobs too; older ones never see them.
            $request->boolean('include_courier'),
            [
                // Rides, module and stage filters and counts are opt-in, so older builds get exactly what they always did.
                'include_rides' => $request->boolean('include_rides'),
                'verticals' => array_filter(array_map('trim', explode(',', (string) $request->query('vertical', '')))),
                'stage' => $request->query('stage'),
                'with_counts' => $request->boolean('with_counts'),
            ]
        );

        return response()->json([
            'success' => true,
            'data' => $result['data'],
            'meta' => $result['meta'],
        ]);
    }
}
