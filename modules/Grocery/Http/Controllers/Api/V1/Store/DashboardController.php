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
 * @group Grocery-Store-Api-Dashboard
 *
 * Store mobile dashboard stats and open/closed toggle.
 */
class DashboardController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsGroceryApiResponse;

    public function __construct(
        private readonly GroceryOrderService $orders,
        private readonly StorePortalContext $portal,
    ) {
    }

    public function stats(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);

        $store = $this->portal->resolveCurrentStore();

        return $this->success(['stats' => $this->orders->dashboardStats($store), 'is_open' => (bool) $store->is_open]);
    }

    public function toggleOpen(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        $validated = $request->validate(['is_open' => 'required|boolean']);

        $store = $this->portal->resolveCurrentStore();
        $store->update(['is_open' => $validated['is_open']]);

        return response()->json([
            'success' => true,
            'message' => $validated['is_open'] ? 'Store is now open.' : 'Store is now closed.',
            'data' => ['is_open' => (bool) $store->is_open],
        ]);
    }
}
