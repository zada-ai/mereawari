<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\ResolvesCustomerZone;
use Modules\Ecommerce\Exceptions\EcommerceCheckoutException;
use Modules\Ecommerce\Models\EcommerceCart;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceDiscoveryService;

/**
 * @group Ecommerce-Api-Cart
 *
 * Authenticated customer cart (many sellers, one cart).
 */
class CartController extends Controller
{
    use FormatsEcommerceApiResponse;
    use ResolvesCustomerZone;

    public function __construct(
        private readonly EcommerceCartService $cart,
        private readonly EcommerceCheckoutQuoteService $quotes,
        private readonly EcommerceDiscoveryService $discovery,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        $zone = $this->customerZone($request);

        return $this->success($this->cart->summary($request->user(), $zone['zone_id']), $this->zoneMeta($zone));
    }

    /**
     * @bodyParam variant_id integer required The variant to add.
     * @bodyParam quantity integer Quantity to add (1-99). Example: 1
     */
    public function storeItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'variant_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.EcommerceCartService::MAX_QUANTITY],
        ]);

        $zone = $this->requireServiceableZone($request);
        $summary = $this->cart->addItem($request->user(), (int) $validated['variant_id'], (int) ($validated['quantity'] ?? 1), $zone['zone_id']);

        return $this->success($summary, $this->zoneMeta($zone), 201);
    }

    public function updateItem(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:'.EcommerceCartService::MAX_QUANTITY]]);
        $zone = $this->customerZone($request);

        return $this->success($this->cart->setQuantity($request->user(), $id, (int) $validated['quantity'], $zone['zone_id']), $this->zoneMeta($zone));
    }

    public function destroyItem(Request $request, int $id): JsonResponse
    {
        $zone = $this->customerZone($request);

        return $this->success($this->cart->remove($request->user(), $id, $zone['zone_id']), $this->zoneMeta($zone));
    }

    public function clear(Request $request): JsonResponse
    {
        $zone = $this->customerZone($request);

        return $this->success($this->cart->clear($request->user(), $zone['zone_id']), $this->zoneMeta($zone));
    }

    /** The customer accepts the current prices of every line. */
    public function refreshPrices(Request $request): JsonResponse
    {
        $zone = $this->customerZone($request);

        return $this->success($this->cart->refreshPrices($request->user(), $zone['zone_id']), $this->zoneMeta($zone));
    }

    /** @return array{location: array, zone_id: string, serviceable: bool, location_required: bool} */
    private function requireServiceableZone(Request $request): array
    {
        $zone = $this->customerZone($request);

        if ($zone['location_required']) {
            throw ValidationException::withMessages(['location' => 'Set your delivery location first.']);
        }
        if (! $zone['serviceable']) {
            throw ValidationException::withMessages(['location' => 'We do not deliver to this location yet.']);
        }

        return $zone;
    }

    /**
     * Coupons and bank offers that could go with this cart, and the one applied now. Empty (not an error) when the cart
     * cannot be priced yet - no location, not served, empty or with items that need attention.
     */
    public function offers(Request $request): JsonResponse
    {
        $zone = $this->customerZone($request);
        $empty = ['offers' => [], 'applied' => null, 'error' => null];
        if ($zone['location_required'] || ! $zone['serviceable']) {
            return $this->success($empty, $this->zoneMeta($zone));
        }
        $cart = EcommerceCart::query()->where('user_id', $request->user()->id)->first();

        try {
            $data = $this->quotes->cartOffers($request->user(), $zone['location'], $zone['zone_id'], $cart?->promo_code);
        } catch (EcommerceCheckoutException) {
            return $this->success($empty, $this->zoneMeta($zone));
        }

        return $this->success($data, $this->zoneMeta($zone));
    }

    /**
     * Apply a coupon to the cart; checkout starts from it.
     *
     * @bodyParam code string required The promo code. Example: BFFSAVE
     */
    public function applyPromo(Request $request): JsonResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'max:50']]);
        $zone = $this->customerZone($request);
        if ($zone['location_required'] || ! $zone['serviceable']) {
            throw ValidationException::withMessages(['code' => 'Set your delivery location to use a coupon.']);
        }
        $code = strtoupper(trim($validated['code']));

        try {
            $data = $this->quotes->cartOffers($request->user(), $zone['location'], $zone['zone_id'], $code);
        } catch (EcommerceCheckoutException $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }
        if ($data['applied'] === null) {
            throw ValidationException::withMessages(['code' => (string) ($data['error'] ?: 'This code cannot be used.')]);
        }
        EcommerceCart::query()->updateOrCreate(['user_id' => $request->user()->id], ['promo_code' => $code]);

        return $this->success($data, $this->zoneMeta($zone));
    }

    public function removePromo(Request $request): JsonResponse
    {
        EcommerceCart::query()->where('user_id', $request->user()->id)->update(['promo_code' => null]);

        return $this->offers($request);
    }

    /** "Related to your cart": in-stock products from the cart's categories (then brands), not already in it. */
    public function related(Request $request): JsonResponse
    {
        $zone = $this->customerZone($request);

        return $this->success($this->discovery->relatedToCart($request->user()->id, $zone['zone_id'], 8), $this->zoneMeta($zone));
    }
}
