<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Enums\EcommercePaymentMethod;
use Modules\Ecommerce\Exceptions\EcommerceCheckoutException;
use Modules\Ecommerce\Models\EcommerceCart;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\ResolvesCustomerZone;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceOrderPresenter;

/**
 * @group Ecommerce-Api-Checkout
 *
 * Price the cart for a delivery address, then place the order. The delivery point is the customer's
 * current location (X-Ecommerce-Lat / X-Ecommerce-Lng or the saved /location), which also decides the zone.
 */
class CheckoutController extends Controller
{
    use FormatsEcommerceApiResponse;
    use ResolvesCustomerZone;

    public function __construct(
        private readonly EcommerceCheckoutQuoteService $quotes,
        private readonly EcommerceCheckoutService $checkout,
        private readonly EcommerceOrderPresenter $presenter,
    ) {
    }

    /** Codes the customer could use with this cart, each with whether it works now and, if not, why. */
    public function promos(Request $request): JsonResponse
    {
        $zone = $this->serviceableZone($request);

        try {
            return $this->success($this->quotes->availablePromos($request->user(), $zone['location'], $zone['zone_id']), $this->zoneMeta($zone));
        } catch (EcommerceCheckoutException $e) {
            return $this->failure($e);
        }
    }

    /** Price the cart: per-seller shipping, totals and the `quote_token` to send when placing. */
    public function quote(Request $request): JsonResponse
    {
        $zone = $this->serviceableZone($request);

        try {
            // No promo_code parameter = the coupon applied in the cart; an empty one = the customer took it off.
            $code = $request->has('promo_code')
                ? $request->query('promo_code')
                : EcommerceCart::query()->where('user_id', $request->user()->id)->value('promo_code');
            $quote = $this->quotes->build($request->user(), $zone['location'], $zone['zone_id'], $code);
        } catch (EcommerceCheckoutException $e) {
            return $this->failure($e);
        }

        return $this->success($this->quotes->present($quote), $this->zoneMeta($zone));
    }

    /**
     * @bodyParam client_token string required Unique per checkout attempt (a UUID); retries with the same token return the same order.
     * @bodyParam quote_token string required From the quote the customer saw.
     * @bodyParam payment_method string required cod or wallet.
     * @bodyParam address string required Delivery address text.
     * @bodyParam contact_name string
     * @bodyParam contact_phone string
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_token' => ['required', 'string', 'min:8', 'max:64'],
            'quote_token' => ['required', 'string', 'size:64'],
            'payment_method' => ['required', Rule::in(array_column(EcommercePaymentMethod::cases(), 'value'))],
            'address' => ['required', 'string', 'max:500'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'promo_code' => ['nullable', 'string', 'max:50'],
        ]);

        $zone = $this->serviceableZone($request);

        if ($validated['payment_method'] === EcommercePaymentMethod::Online->value && $this->enabledGateways() === []) {
            throw ValidationException::withMessages(['payment_method' => 'Online payment is not available right now.']);
        }

        try {
            $result = $this->checkout->place($request->user(), $validated + [
                'lat' => $zone['location']['lat'],
                'lng' => $zone['location']['lng'],
            ], $zone['zone_id']);
        } catch (EcommerceCheckoutException $e) {
            return $this->failure($e);
        }

        return $this->success(
            $this->presenter->order($result['order']),
            ['replayed' => $result['replayed']],
            $result['replayed'] ? 200 : 201
        );
    }

    /**
     * Online payment gateways the customer can pay with: the same list Grocery and Food offer. The app opens
     * the chosen gateway's `url` with the order id and amount appended.
     */
    public function paymentGateways(Request $request): JsonResponse
    {
        return $this->success(app(\App\Services\PaymentGatewayListService::class)->listForApi(false));
    }

    /** @return list<array<string, mixed>> */
    private function enabledGateways(): array
    {
        if (! class_exists(\App\Services\PaymentGatewayListService::class)) {
            return [];
        }
        $all = app(\App\Services\PaymentGatewayListService::class)->listForApi(false);

        return array_values(array_filter($all, fn ($g) => ($g['enabled'] ?? false) && ! empty($g['url'])));
    }

    /** @return array{location: array, zone_id: string, serviceable: bool, location_required: bool} */
    private function serviceableZone(Request $request): array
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

    private function failure(EcommerceCheckoutException $e): JsonResponse
    {
        return response()->json(array_filter([
            'success' => false,
            'error_code' => $e->errorCode,
            'message' => $e->getMessage(),
            'issues' => $e->issues ?: null,
            'quote' => $e->quote ? $e->quote : null,
        ], fn ($v) => $v !== null), $e->httpStatus);
    }
}
