<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Services\PharmacyCustomerOrderService;
use Modules\Pharmacy\Transformers\PharmacyOrderTransformer;

/**
 * @group Pharmacy-Api-Orders
 *
 * Authenticated customer order history listing.
 */
class OrderController extends Controller
{
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly PharmacyCustomerOrderService $orders,
        private readonly PharmacyOrderTransformer $orderTransformer,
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
