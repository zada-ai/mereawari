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
 * @group Food-Store-Refunds
 *
 * Store portal refund request list for the active branch.
 */
class RefundController extends Controller
{
    use ResolvesStorePortal;

    /**
     * RefundController constructor.
     *
     * @param FoodOrderService $orders
     */
    public function __construct(private readonly FoodOrderService $orders)
    {
    }

    /**
     * Render the store refunds index page.
     */
    public function index(): Response
    {
        if (! $this->portal()->canManageMenu()) {
            abort(403, 'Refunds are not available for your role.');
        }

        return Inertia::render('food-delivery/store/refunds/index', $this->portalPageProps());
    }

    /**
     * Paginated list of refunds for the active branch.
     */
    public function list(Request $request): JsonResponse
    {
        if (! $this->portal()->canManageMenu()) {
            return response()->json(['alertMessage' => 'Refunds are not available for your role.'], 403);
        }

        $store = $this->ownedStore();
        $paginator = $this->orders->paginateRefundsForStore($store, [
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('limit', 15),
        ]);

        return response()->json([
            'results' => $paginator->items(),
            'paginator' => $paginator,
        ]);
    }
}
