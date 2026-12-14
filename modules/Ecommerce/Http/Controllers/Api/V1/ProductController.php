<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\ResolvesCustomerZone;
use Modules\Ecommerce\Services\EcommerceDeliveryEstimateService;
use Modules\Ecommerce\Services\EcommerceDiscoveryService;

/**
 * @group Ecommerce-Api-Products
 *
 * Browse, search and read products visible in the customer's zone.
 */
class ProductController extends Controller
{
    use FormatsEcommerceApiResponse;
    use ResolvesCustomerZone;

    public function __construct(private readonly EcommerceDiscoveryService $discovery)
    {
    }

    /**
     * @queryParam q string Search words (name, brand, category, SKU).
     * @queryParam category_id integer Includes sub-categories.
     * @queryParam brand_id integer
     * @queryParam store_id integer Only one seller.
     * @queryParam min_price number
     * @queryParam max_price number
     * @queryParam in_stock boolean
     * @queryParam on_sale boolean Only products with a discount (compare-at price above price)
     * @queryParam sort string relevance|newest|price_asc|price_desc|discount
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
            'store_id' => ['nullable', 'integer'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'in_stock' => ['nullable'],
            'on_sale' => ['nullable'],
            'sort' => ['nullable', 'in:relevance,newest,price_asc,price_desc,discount'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.EcommerceDiscoveryService::MAX_PER_PAGE],
        ]);

        $zone = $this->customerZone($request);
        $page = $this->discovery->paginate($zone['zone_id'], $request->only([
            'q', 'category_id', 'brand_id', 'store_id', 'min_price', 'max_price', 'in_stock', 'on_sale', 'sort', 'page', 'per_page',
        ]));

        return $this->success($page->items(), $this->paginationMeta($page) + $this->zoneMeta($zone));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $zone = $this->customerZone($request);
        $product = $this->discovery->product($id, $zone['zone_id']);

        if ($product === null) {
            return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
        }

        return $this->success($product, $this->zoneMeta($zone));
    }

    /**
     * The product page's "Delivery & Services" card for the customer's saved location: courier fee (and whether the
     * seller's free-shipping threshold is met), a delivery-time estimate in minutes, and cash-on-delivery availability.
     *
     * @queryParam variant_id integer Price the delivery for this variant (default: the cheapest in stock).
     * @queryParam quantity integer Units (default 1).
     */
    public function delivery(Request $request, int $id, EcommerceDeliveryEstimateService $estimates): JsonResponse
    {
        $request->validate(['variant_id' => ['nullable', 'integer'], 'quantity' => ['nullable', 'integer', 'min:1', 'max:20']]);
        $zone = $this->customerZone($request);
        $product = $this->discovery->productForDelivery($id, $zone['zone_id']);

        if ($product === null) {
            return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
        }

        $data = $estimates->estimate(
            $product,
            ['lat' => (float) $zone['location']['lat'], 'lng' => (float) $zone['location']['lng']],
            $zone['zone_id'],
            $request->user('sanctum'),
            $request->filled('variant_id') ? (int) $request->input('variant_id') : null,
            (int) $request->input('quantity', 1),
        );

        return $this->success($data, $this->zoneMeta($zone));
    }

    /** @queryParam limit integer 1-20, default 8. */
    public function related(Request $request, int $id): JsonResponse
    {
        $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:20']]);
        $zone = $this->customerZone($request);

        if ($this->discovery->productForDelivery($id, $zone['zone_id']) === null) {
            return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
        }

        return $this->success($this->discovery->related($id, $zone['zone_id'], (int) $request->input('limit', 8)), $this->zoneMeta($zone));
    }

    public function suggest(Request $request): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'max:100']]);
        $zone = $this->customerZone($request);

        return $this->success($this->discovery->suggest((string) $request->query('q'), $zone['zone_id']), $this->zoneMeta($zone));
    }

    public function filters(Request $request): JsonResponse
    {
        $zone = $this->customerZone($request);

        return $this->success($this->discovery->filters($zone['zone_id']), $this->zoneMeta($zone));
    }

    /** A seller's public page (their products come from `products?store_id=`). */
    public function seller(Request $request, int $id): JsonResponse
    {
        $zone = $this->customerZone($request);
        $seller = $this->discovery->seller($id, $zone['zone_id']);

        if ($seller === null) {
            return response()->json(['success' => false, 'message' => 'Seller not found.'], 404);
        }

        return $this->success($seller, $this->zoneMeta($zone));
    }
}
