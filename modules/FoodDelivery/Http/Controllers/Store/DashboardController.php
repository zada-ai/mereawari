<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Services\FoodOrderService;

/**
 * @group Food-Store-Dashboard
 *
 * Store portal home dashboard with order stats and open/closed toggle.
 */
class DashboardController extends Controller
{
    use ResolvesStorePortal;

    /**
     * DashboardController constructor.
     *
     * @param FoodOrderService $orders
     */
    public function __construct(private readonly FoodOrderService $orders)
    {
    }

    /**
     * Render the store dashboard with today's order and revenue stats.
     */
    public function index(): Response
    {
        $store = $this->portal()->currentStore();
        $stats = [
            'today_orders' => 0,
            'today_revenue' => 0,
            'pending_orders' => 0,
            'preparing_orders' => 0,
            'today_pos_orders' => 0,
            'today_online_orders' => 0,
            'today_pos_revenue' => 0,
            'today_online_revenue' => 0,
        ];

        if ($store) {
            $stats = $this->orders->dashboardStats($store);
        }

        return Inertia::render('food-delivery/store/dashboard', array_merge($this->portalPageProps(), [
            'stats' => $stats,
        ]));
    }

    /**
     * Return live dashboard stats and current open/closed status for the branch.
     */
    public function stats(): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $store = $this->ownedStore();

        return response()->json([
            'stats' => $this->orders->dashboardStats($store),
            'is_open' => (bool) $store->is_open,
        ]);
    }

    /**
     * Toggle whether the current branch is open for new orders.
     */
    public function toggleOpen(Request $request): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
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
