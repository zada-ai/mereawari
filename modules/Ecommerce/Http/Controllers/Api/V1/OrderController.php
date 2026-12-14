<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Services\EcommerceOrderListFilter;
use Modules\Ecommerce\Services\EcommerceOrderPresenter;
use Modules\Ecommerce\Services\EcommerceOrderService;

/**
 * @group Ecommerce-Api-Orders
 *
 * The signed-in customer's orders: history, detail with per-seller timeline, and cancelling one seller's share.
 */
class OrderController extends Controller
{
    use FormatsEcommerceApiResponse;
    use \Modules\Ecommerce\Http\Controllers\Api\Concerns\ResolvesCustomerZone;

    public function __construct(
        private readonly EcommerceOrderService $orders,
        private readonly EcommerceOrderPresenter $presenter,
    ) {
    }

    /**
     * @queryParam q string Order number, package number, product or seller name.
     * @queryParam status[] string on_the_way | delivered | cancelled | returned (any of them).
     * @queryParam period[] string last_30_days | year:YYYY | older:YYYY (any of them).
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'array', 'max:4'],
            'status.*' => ['string', 'in:'.implode(',', EcommerceOrderListFilter::STATUS_GROUPS)],
            'period' => ['nullable', 'array', 'max:6'],
            'period.*' => ['string', 'regex:/^(last_30_days|year:\d{4}|older:\d{4})$/'],
        ]);

        $page = app(EcommerceOrderListFilter::class)->apply(
            EcommerceOrder::query()->where('user_id', $request->user()->id), $filters
        )
            ->with(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests', 'subOrders.returns', 'subOrders.deliveryRating'])
            ->orderByDesc('placed_at')->orderByDesc('order_no')
            ->paginate(15);

        $meta = $this->paginationMeta($page);
        // The header says "N total purchases" whatever is filtered.
        $meta['total_all'] = array_filter($filters) === [] ? $meta['total'] : EcommerceOrder::query()->where('user_id', $request->user()->id)->count();

        return $this->success($page->getCollection()->map(fn ($o) => $this->presenter->order($o))->all(), $meta);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $order = EcommerceOrder::query()
            ->where('user_id', $request->user()->id)
            ->with(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests', 'subOrders.returns', 'subOrders.deliveryRating', 'events'])
            ->find($id);
        abort_unless($order, 404, 'Order not found.');

        $data = $this->presenter->order($order);
        $data['payment'] = $this->presenter->paymentOf($order);
        $data['timeline'] = $order->events->map(fn ($e) => [
            'sub_order_id' => $e->ecommerce_sub_order_id,
            'type' => $e->type,
            'actor' => $e->actor,
            'note' => $e->note,
            'at' => $e->created_at?->toIso8601String(),
        ])->all();

        return $this->success($data);
    }

    /**
     * Put the items of this order (or one package of it) back in the cart.
     *
     * @bodyParam sub_order_id integer Only this package; omit for the whole order.
     */
    public function buyAgain(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['sub_order_id' => ['nullable', 'integer']]);
        $order = EcommerceOrder::query()->where('user_id', $request->user()->id)->find($id);
        abort_unless($order, 404, 'Order not found.');
        if (! empty($validated['sub_order_id'])) {
            abort_unless($order->subOrders()->whereKey($validated['sub_order_id'])->exists(), 404, 'Order not found.');
        }

        $zone = $this->customerZone($request);
        if ($zone['location_required']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['location' => 'Set your delivery location first.']);
        }
        if (! $zone['serviceable']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['location' => 'We do not deliver to this location yet.']);
        }

        $result = app(\Modules\Ecommerce\Services\EcommerceBuyAgainService::class)->run($request->user(), $order, $validated['sub_order_id'] ?? null, $zone['zone_id']);
        $result['cart_item_count'] = (int) (app(\Modules\Ecommerce\Services\EcommerceCartService::class)->summary($request->user(), $zone['zone_id'])['item_count'] ?? 0);

        return $this->success($result);
    }

    /** Rate the courier who brought one package (once, within a week of its arrival). */
    public function rateDelivery(Request $request, string $id, int $subOrderId): JsonResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:500'],
            'tags' => ['nullable', 'array', 'max:8'],
            'tags.*' => ['string', 'max:40'],
        ]);
        $order = EcommerceOrder::query()->where('user_id', $request->user()->id)->find($id);
        abort_unless($order && $order->subOrders()->whereKey($subOrderId)->exists(), 404, 'Order not found.');

        try {
            app(\Modules\Ecommerce\Services\EcommerceDeliveryRatingService::class)->rate($request->user(), $subOrderId, (int) $validated['rating'], $validated['comment'] ?? null, $validated['tags'] ?? []);
        } catch (EcommerceOrderException $e) {
            return response()->json(['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }

        return $this->success($this->presenter->order($order->fresh(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests', 'subOrders.returns', 'subOrders.deliveryRating'])));
    }

    /** Where one package is, who is bringing it, and what the track screen needs (the courier's live position comes from Firebase). */
    public function tracking(Request $request, string $id, int $subOrderId): JsonResponse
    {
        $order = EcommerceOrder::query()->where('user_id', $request->user()->id)->find($id);
        $sub = $order?->subOrders()->whereKey($subOrderId)->first();
        abort_unless($sub, 404, 'Order not found.');

        $from = $request->validate(['from_lat' => 'nullable|numeric|between:-90,90', 'from_lng' => 'nullable|numeric|between:-180,180']);
        $courierAt = isset($from['from_lat'], $from['from_lng']) ? ['lat' => (float) $from['from_lat'], 'lng' => (float) $from['from_lng']] : null;

        return $this->success(app(\Modules\Ecommerce\Services\EcommerceTrackingService::class)->build($sub, $courierAt));
    }

    /** A short-lived link to the customer invoice (a web page the browser can print or save as PDF). */
    public function invoiceLink(Request $request, string $id): JsonResponse
    {
        $order = EcommerceOrder::query()->where('user_id', $request->user()->id)->with('subOrders')->find($id);
        abort_unless($order, 404, 'Order not found.');
        if (! $order->subOrders->contains(fn ($s) => $s->status === \Modules\Ecommerce\Enums\EcommerceSubOrderStatus::Delivered)) {
            return response()->json(['success' => false, 'error_code' => 'not_delivered', 'message' => 'An invoice is available once a package has been delivered.'], 409);
        }
        $expires = now()->addMinutes(15);

        return $this->success(['url' => \Illuminate\Support\Facades\URL::temporarySignedRoute('ecommerce.invoice.show', $expires, ['order' => $order->id]), 'expires_at' => $expires->toIso8601String()]);
    }

    /** Abandon an online order that has not been paid for: every unpaid seller share is released at once. */
    public function cancelUnpaid(Request $request, string $id): JsonResponse
    {
        try {
            $this->orders->cancelUnpaidOrder($id, $request->user());
        } catch (EcommerceOrderException $e) {
            return response()->json(['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }

        $order = EcommerceOrder::query()->where('user_id', $request->user()->id)->with(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests', 'subOrders.returns'])->findOrFail($id);

        return $this->success($this->presenter->order($order));
    }

    /** @bodyParam reason string Optional reason shown to the seller. */
    /** What cancelling this seller share would cost right now: the fee, what comes back, and a plain-words warning. */
    public function cancelQuote(Request $request, string $id, int $subOrderId): JsonResponse
    {
        $order = EcommerceOrder::query()->where('user_id', $request->user()->id)->find($id);
        $sub = $order?->subOrders()->whereKey($subOrderId)->first();
        abort_unless($sub, 404, 'Order not found.');

        return $this->success(app(\Modules\Ecommerce\Services\EcommerceCancellationService::class)->quote($sub));
    }

    public function cancelSubOrder(Request $request, string $id, int $subOrderId): JsonResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $order = EcommerceOrder::query()->where('user_id', $request->user()->id)->find($id);
        abort_unless($order && $order->subOrders()->whereKey($subOrderId)->exists(), 404, 'Order not found.');

        try {
            $this->orders->cancelByCustomer($subOrderId, $request->user(), $validated['reason'] ?? null);
        } catch (EcommerceOrderException $e) {
            return response()->json(['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }

        return $this->success($this->presenter->order($order->fresh(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests', 'subOrders.returns'])));
    }
}
