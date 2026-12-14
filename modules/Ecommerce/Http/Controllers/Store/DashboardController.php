<?php

namespace Modules\Ecommerce\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Ecommerce\Services\EcommerceCatalogStatsService;

/**
 * @group Ecommerce-Store-Dashboard
 *
 * Seller portal home: catalog and stock headlines plus the open/closed toggle.
 */
class DashboardController extends Controller
{
    use ResolvesStorePortal;

    public function __construct(private readonly EcommerceCatalogStatsService $stats)
    {
    }

    /**
     * Render the seller dashboard.
     */
    public function index(): Response
    {
        $store = $this->portal()->currentStore();
        $stats = $store ? $this->stats->forStore($store) : [];

        return Inertia::render('ecommerce/store/dashboard', array_merge($this->portalPageProps(), [
            'stats' => $stats,
        ]));
    }

    /**
     * Return live dashboard stats and current open/closed status for the branch.
     */
    public function stats(): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $store = $this->ownedStore();

        return response()->json([
            'stats' => $this->stats->forStore($store),
            'is_open' => (bool) $store->is_open,
        ]);
    }

    /**
     * Toggle whether the current branch is open for new orders.
     */
    public function toggleOpen(Request $request): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $store = $this->ownedStore();
        $validated = $request->validate([
            'is_open' => 'required|boolean',
        ]);

        $store->update(['is_open' => $validated['is_open']]);

        return response()->json([
            'successMessage' => $validated['is_open'] ? 'Store is now open.' : 'Store is now closed.',
            'is_open' => (bool) $store->is_open,
        ]);
    }
}
