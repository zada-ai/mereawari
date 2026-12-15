<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Transformers\FoodOrderTransformer;

/**
 * @group Food-Api-Orders
 *
 * Authenticated customer order history listing.
 */
class OrderController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * OrderController constructor.
     *
     * @param FoodOrderTransformer $orderTransformer
     */
    public function __construct(private readonly FoodOrderTransformer $orderTransformer) {}

    /**
     * Paginated list of the authenticated customer's food orders.
     *
     * @queryParam per_page integer optional Page size. Example: 15
     */
    public function index(Request $request): JsonResponse
    {
        $paginator = FoodOrder::query()
            ->where('user_id', $request->user()->id)
            ->with(['store', 'items.menuItem', 'review.itemRatings'])
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 15));

        $data = $paginator->getCollection()
            ->map(fn (FoodOrder $order) => $this->orderTransformer->transform($order))
            ->values()
            ->all();

        return $this->success($data, $this->paginationMeta($paginator));
    }
}
