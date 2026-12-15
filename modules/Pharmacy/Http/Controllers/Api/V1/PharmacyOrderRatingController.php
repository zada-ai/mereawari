<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Services\PharmacyCustomerOrderService;
use Modules\Pharmacy\Services\PharmacyOrderRatingService;
use Modules\Pharmacy\Transformers\PharmacyOrderTransformer;

/**
 * @group Pharmacy-Api-Order-Ratings
 *
 * Customer post-order rating form and submit/skip for store, driver, and items.
 */
class PharmacyOrderRatingController extends Controller
{
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly PharmacyCustomerOrderService $orders,
        private readonly PharmacyOrderRatingService $ratings,
        private readonly PharmacyOrderTransformer $orderTransformer,
    ) {
    }

    /**
     * Return the rating form state for a delivered customer order.
     *
     * @urlParam orderId string required Order id.
     */
    public function showForm(Request $request, string $orderId): JsonResponse
    {
        $order = $this->orders->findForUser($request->user(), $orderId);
        $order->loadMissing(['review.itemRatings']);

        return $this->success($this->ratings->buildRatingForm($order));
    }

    /**
     * Submit store/driver/item ratings for an order, or skip rating.
     *
     * @urlParam orderId string required Order id.
     * @bodyParam skip boolean optional When true, skip rating without scores.
     * @bodyParam store_rating integer optional Store rating 1-5.
     * @bodyParam store_comment string optional Store comment. Max 1000 chars.
     * @bodyParam driver_rating integer optional Driver rating 1-5.
     * @bodyParam driver_comment string optional Driver comment. Max 1000 chars.
     * @bodyParam items object[] optional Per-item ratings.
     * @bodyParam items[].order_item_id integer required Order item id when items are sent.
     * @bodyParam items[].rating integer required Item rating 1-5.
     * @bodyParam items[].comment string optional Item comment. Max 500 chars.
     */
    public function store(Request $request, string $orderId): JsonResponse
    {
        $validated = $request->validate([
            'skip' => ['sometimes', 'boolean'],
            'store_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'store_comment' => ['nullable', 'string', 'max:1000'],
            'driver_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'driver_comment' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.order_item_id' => ['required_with:items', 'integer'],
            'items.*.rating' => ['required_with:items.*.order_item_id', 'integer', 'min:1', 'max:5'],
            'items.*.comment' => ['nullable', 'string', 'max:500'],
        ]);

        $order = $this->orders->findForUser($request->user(), $orderId);
        $order->loadMissing(['items', 'store']);

        if (! empty($validated['skip'])) {
            $order = $this->ratings->skip($order, $request->user());
        } else {
            $order = $this->ratings->submit($order, $request->user(), $validated);
        }

        return $this->success([
            'order' => $this->orderTransformer->transform($order),
            'rating_form' => $this->ratings->buildRatingForm($order),
        ]);
    }
}
