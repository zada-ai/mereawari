<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\FoodOrderService;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Store-Api-Dashboard
 *
 * Store mobile dashboard stats and open/closed toggle.
 */
class DashboardController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * DashboardController constructor.
     *
     * @param FoodOrderService $orders
     * @param StorePortalContext $portal
     */
    public function __construct(
        private readonly FoodOrderService $orders,
        private readonly StorePortalContext $portal
    ) {
    }

    /**
     * Return live dashboard stats and current open/closed status for the branch.
     */
    public function stats(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);

        $store = $this->portal->resolveCurrentStore();

        return $this->success([
            'stats' => $this->orders->dashboardStats($store),
            'is_open' => (bool) $store->is_open,
        ]);
    }

    /**
     * Toggle whether the current branch is open for new orders.
     *
     * @bodyParam is_open boolean required Whether the store should accept new orders.
     */
    public function toggleOpen(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);

        $validated = $request->validate([
            'is_open' => 'required|boolean',
        ]);

        $store = $this->portal->resolveCurrentStore();
        $store->update(['is_open' => $validated['is_open']]);

        return response()->json([
            'success' => true,
            'message' => $validated['is_open'] ? 'Store is now open.' : 'Store is now closed.',
            'data' => [
                'is_open' => (bool) $store->is_open,
            ],
        ]);
    }
}
