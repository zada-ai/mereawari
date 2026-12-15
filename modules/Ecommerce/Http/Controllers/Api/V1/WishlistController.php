<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\ResolvesCustomerZone;
use Modules\Ecommerce\Services\EcommerceWishlistService;

/**
 * @group Ecommerce-Api-Wishlist
 *
 * Authenticated customer wishlist: products saved for later.
 */
class WishlistController extends Controller
{
    use FormatsEcommerceApiResponse;
    use ResolvesCustomerZone;

    public function __construct(private readonly EcommerceWishlistService $wishlist)
    {
    }

    /**
     * Saved products the customer can buy here, newest saved first.
     *
     * @queryParam page integer Page number. Example: 1
     */
    public function index(Request $request): JsonResponse
    {
        $zone = $this->customerZone($request);
        $result = $this->wishlist->list($request->user(), $zone['zone_id'], (int) $request->query('page', 1));

        return $this->success($result['items'], $this->zoneMeta($zone) + [
            'total' => $result['total'], 'current_page' => $result['page'], 'last_page' => max((int) ceil($result['total'] / $result['per_page']), 1), 'per_page' => $result['per_page'], 'has_more' => $result['has_more'],
        ]);
    }

    /** Every saved product id (for the hearts on cards). */
    public function ids(Request $request): JsonResponse
    {
        return $this->success($this->wishlist->ids($request->user()));
    }

    /** @bodyParam product_id integer required The product to save. */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['product_id' => ['required', 'integer']]);
        $this->wishlist->add($request->user(), (int) $validated['product_id']);

        return $this->success(['product_id' => (int) $validated['product_id']], [], 201);
    }

    public function destroy(Request $request, int $productId): JsonResponse
    {
        $this->wishlist->remove($request->user(), $productId);

        return $this->success(['product_id' => $productId]);
    }

    /**
     * Move saved products to the cart. Omit product_ids to move everything that can move.
     *
     * @bodyParam product_ids integer[] Products to move.
     */
    public function moveToCart(Request $request): JsonResponse
    {
        $validated = $request->validate(['product_ids' => ['nullable', 'array', 'max:'.EcommerceWishlistService::MAX_ITEMS], 'product_ids.*' => ['integer']]);
        $zone = $this->customerZone($request);

        return $this->success($this->wishlist->moveToCart($request->user(), $zone['zone_id'], $validated['product_ids'] ?? null), $this->zoneMeta($zone));
    }
}
