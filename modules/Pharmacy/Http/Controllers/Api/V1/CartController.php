<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Services\PharmacyCartService;
use Modules\Pharmacy\Services\LocationSessionService;
use Modules\Pharmacy\Transformers\PharmacyCartTransformer;

/**
 * @group Pharmacy-Api-Cart
 *
 * Authenticated customer cart: view, add, update, remove, and clear items.
 */
class CartController extends Controller
{
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly PharmacyCartService $cartService,
        private readonly PharmacyCartTransformer $cartTransformer,
        private readonly LocationSessionService $location,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        $summary = $this->cartService->getCartSummary($request->user());
        $deliveryLocation = $this->location->resolve($request);

        return $this->success($this->cartTransformer->transform($summary, $deliveryLocation));
    }

    /**
     * @bodyParam pharmacy_product_id integer required Product id.
     * @bodyParam quantity integer optional Quantity (1-99). Example: 1
     */
    public function storeItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pharmacy_product_id' => ['required', 'integer', 'exists:pharmacy_products,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        $summary = $this->cartService->addItem($request->user(), $validated);
        $deliveryLocation = $this->location->resolve($request);

        return $this->success($this->cartTransformer->transform($summary, $deliveryLocation), [], 201);
    }

    public function updateItem(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:99']]);

        $summary = $this->cartService->updateItemQuantity($request->user(), $id, (int) $validated['quantity']);
        $deliveryLocation = $this->location->resolve($request);

        return $this->success($this->cartTransformer->transform($summary, $deliveryLocation));
    }

    public function destroyItem(Request $request, int $id): JsonResponse
    {
        $summary = $this->cartService->removeItem($request->user(), $id);
        $deliveryLocation = $this->location->resolve($request);

        return $this->success($this->cartTransformer->transform($summary, $deliveryLocation));
    }

    public function clear(Request $request): JsonResponse
    {
        $summary = $this->cartService->clearCart($request->user());
        $deliveryLocation = $this->location->resolve($request);

        return $this->success($this->cartTransformer->transform($summary, $deliveryLocation));
    }
}
