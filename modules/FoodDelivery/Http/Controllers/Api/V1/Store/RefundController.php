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
 * @group Food-Store-Api-Refunds
 *
 * Store mobile read-only refund list for the active branch.
 */
class RefundController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * RefundController constructor.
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
     * Paginated list of refunds for the active branch.
     */
    public function index(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);

        $store = $this->portal->resolveCurrentStore();
        $paginator = $this->orders->paginateRefundsForStore($store, [
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('limit', $request->integer('per_page', 15)),
        ]);

        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }
}
