<?php

namespace Modules\Grocery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Services\GroceryCustomerOrderService;
use Modules\Grocery\Transformers\GroceryOrderTransformer;

/**
 * @group Grocery-Api-Orders
 *
 * Authenticated customer order history listing.
 */
class OrderController extends Controller
{
    use FormatsGroceryApiResponse;

    public function __construct(
        private readonly GroceryCustomerOrderService $orders,
        private readonly GroceryOrderTransformer $orderTransformer,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->orders->paginateForUser($request->user(), $request->integer('page', 1), $request->integer('per_page', 15));

        $data = $paginator->getCollection()
            ->map(fn ($order) => $this->orderTransformer->transform($order))
            ->values()
            ->all();

        return $this->success($data, $this->paginationMeta($paginator));
    }
}
