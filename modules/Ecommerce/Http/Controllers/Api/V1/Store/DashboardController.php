<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Services\EcommerceCatalogStatsService;
use Modules\Ecommerce\Services\StorePortalContext;

/**
 * @group Ecommerce-Store-Api-Dashboard
 *
 * Store mobile dashboard stats and open/closed toggle.
 */
class DashboardController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsEcommerceApiResponse;

    public function __construct(
        private readonly EcommerceCatalogStatsService $stats,
        private readonly StorePortalContext $portal,
    ) {
    }

    public function stats(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        $store = $this->portal->resolveCurrentStore();

        return $this->success([
            'stats' => $this->stats->forStore($store),
            'orders' => app(\Modules\Ecommerce\Services\EcommerceOrderService::class)->counts($store->id),
            'is_open' => (bool) $store->is_open,
        ]);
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
