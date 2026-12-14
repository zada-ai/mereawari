<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Services\PharmacyOrderService;
use Modules\Pharmacy\Services\StorePortalContext;

/**
 * @group Pharmacy-Store-Api-Refunds
 *
 * Store mobile read-only refund list for the active branch.
 */
class RefundController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly PharmacyOrderService $orders,
        private readonly StorePortalContext $portal,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        $store = $this->portal->resolveCurrentStore();
        $paginator = $this->orders->paginateRefundsForStore($store, [
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('limit', $request->integer('per_page', 15)),
        ]);

        return response()->json(['success' => true, 'data' => $paginator->items(), 'meta' => $this->paginationMeta($paginator)]);
    }
}
