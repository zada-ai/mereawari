<?php

namespace Modules\Grocery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Grocery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Services\GroceryOrderService;
use Modules\Grocery\Services\StorePortalContext;

/**
 * @group Grocery-Store-Api-Refunds
 *
 * Store mobile read-only refund list for the active branch.
 */
class RefundController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsGroceryApiResponse;

    public function __construct(
        private readonly GroceryOrderService $orders,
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
