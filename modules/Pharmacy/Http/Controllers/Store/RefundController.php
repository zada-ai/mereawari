<?php

namespace Modules\Pharmacy\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Pharmacy\Services\PharmacyOrderService;

/**
 * @group Pharmacy-Store-Refunds
 *
 * Store portal read-only view of refund requests for the active branch.
 */
class RefundController extends Controller
{
    use ResolvesStorePortal;

    public function __construct(private readonly PharmacyOrderService $orders)
    {
    }

    /**
     * Render the store refunds index page.
     */
    public function index(): Response
    {
        if (! $this->portal()->canManageInventory()) {
            abort(403, 'Refunds are not available for your role.');
        }

        return Inertia::render('pharmacy-delivery/store/refunds/index', $this->portalPageProps());
    }

    /**
     * Paginated refund requests for the active branch.
     */
    public function list(Request $request): JsonResponse
    {
        if (! $this->portal()->canManageInventory()) {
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
