<?php

namespace Modules\Courier\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Payment\UserWallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierParcelCategory;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Models\CourierSizeTier;
use Modules\Courier\Services\CourierCancellationFeeService;
use Modules\Courier\Services\CourierCancellationReasonService;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPaymentService;
use Modules\Courier\Services\CourierQuoteService;
use Modules\Courier\Services\CourierRatingService;
use Modules\Courier\Services\CourierTipService;
use Modules\Courier\Services\CourierSettingsService;
use Modules\Courier\Services\CourierZoneResolver;
use Modules\Courier\Support\CourierCustomerPresenter;
use Modules\Courier\Support\CourierJobRules;

/**
 * @group Courier-Api-Customer
 *
 * Customer app: price, place, list, track and cancel courier jobs.
 */
class CourierCustomerController extends Controller
{
    public function __construct(
        private readonly CourierOrderService $orders,
        private readonly CourierQuoteService $quotes,
        private readonly CourierSettingsService $settings,
        private readonly CourierZoneResolver $zones,
        private readonly CourierPaymentService $payments,
        private readonly CourierTipService $tips,
        private readonly CourierRatingService $ratings,
        private readonly CourierCancellationReasonService $cancelReasons,
        private readonly CourierCancellationFeeService $cancellationFees,
        private readonly \Modules\Courier\Services\CourierDisputeService $disputes,
    ) {
    }

    /** What the booking form needs: tiers, enabled service levels, payment options, limits. */
    public function config(Request $request): JsonResponse
    {
        $hasExpress = CourierPricingRule::query()->where('active', true)->where('service_level', 'express')->exists();

        return $this->ok([
            'service_levels' => array_values(array_filter([
                ['key' => 'standard'],
                $hasExpress ? ['key' => 'express'] : null,
                ['key' => 'scheduled'],
            ])),
            'size_tiers' => CourierSizeTier::query()->where('active', true)->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'code', 'name', 'max_weight_kg', 'fare_amount']),
            // Blocked ones are listed too so the app can say "we do not carry this" instead of hiding it.
            'categories' => CourierParcelCategory::query()->with('translations')->where('active', true)
                ->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (CourierParcelCategory $c) => $c->toCustomer() + ['from_price' => round($this->cheapestDelivery() + (float) $c->surcharge, 2)])->values(),
            'payment_methods' => $this->payments->availableMethods(),
            'tips' => $this->tips->config(),
            'cancellation' => ['reasons' => $this->cancelReasons->payloads(), 'reason_required' => $this->cancelReasons->required()],
            'rating_tags' => CourierRatingService::tags(),
            'wallet_balance' => (float) UserWallet::query()->where('user_id', $request->user()->id)->value('amount_balance'),
            'limits' => [
                'max_stops' => $this->settings->int('courier_max_stops_per_job', 10),
                'max_parcels' => $this->settings->int('courier_max_parcels_per_job', 20),
            ],
            'pod_defaults' => $this->settings->defaultPodRequirements(),
        ]);
    }

    public function quote(Request $request): JsonResponse
    {
        $data = $this->validated($request, withPayment: false);

        return $this->guard(function () use ($request, $data) {
            $data = $this->withZone($data);

            $quote = $this->quotes->quote([
                'stops' => $data['stops'],
                'parcels' => $data['parcels'],
                'zone_id' => $data['zone_id'] ?? null,
                'service_level' => $data['service_level'],
                'cod_amount' => collect($data['stops'])->sum(fn ($s) => (float) ($s['cod_amount'] ?? 0)),
                'promo_code' => $data['promo_code'] ?? null,
                'user_id' => $request->user()->id,
            ]);

            // Only what the customer pays: the driver/platform split and rule ids stay server-side.
            return ['quote' => [
                'service_level' => $quote['service_level'],
                'distance_km' => $quote['distance_km'],
                'base_fare' => $quote['base_fare'],
                'distance_fare' => $quote['distance_fare'],
                'extra_stop_fare' => $quote['extra_stop_fare'],
                'size_fare' => $quote['size_fare'],
                'surcharge' => $quote['surcharge'],
                'discount' => $quote['discount'],
                'promo_code' => $quote['promo_code'],
                'service_tax' => $quote['service_tax'],
                'total_price' => $quote['total_price'],
            ]];
        });
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, withPayment: true);

        return $this->guard(function () use ($request, $data) {
            $data = $this->withZone($data);

            // Customers may tighten proof of delivery (ask for a code) but never loosen the house defaults.
            $defaults = $this->settings->defaultPodRequirements();
            $data['pod_requirements'] = [
                'photo' => $defaults['photo'],
                'otp' => $defaults['otp'] || (bool) ($request->boolean('require_delivery_code')),
                'signature' => $defaults['signature'],
            ];

            $order = $this->orders->create([
                'user_id' => $request->user()->id,
                'channel' => 'app',
                'dispatch_mode' => 'pool',
                'vehicle_type_id' => null,
            ] + $data);

            return CourierCustomerPresenter::detail($order->fresh(['stops', 'parcels', 'driver']));
        });
    }

    public function index(Request $request): JsonResponse
    {
        $filter = $request->query('filter'); // active | past | null (all)

        $orders = CourierOrder::query()
            ->where('user_id', $request->user()->id)
            ->with(['stops', 'parcels.category.translations', 'driver'])
            ->when($filter === 'active', fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled', 'failed', 'expired']))
            ->when($filter === 'past', fn ($q) => $q->whereIn('status', ['completed', 'cancelled', 'failed', 'expired']))
            ->latest()
            ->paginate(min(max((int) $request->query('per_page', 15), 1), 50));

        return $this->ok([
            'orders' => $orders->getCollection()->map(fn (CourierOrder $o) => CourierCustomerPresenter::card($o))->values(),
            'meta' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'total' => $orders->total()],
        ]);
    }

    /** "Track your package": find one of the customer's own orders by its number (case and spacing don't matter). */
    public function lookup(Request $request): JsonResponse
    {
        $v = $request->validate(['order_no' => ['required', 'string', 'max:64']]);

        $order = CourierOrder::query()
            ->where('user_id', $request->user()->id)
            ->where('order_no', strtoupper(trim($v['order_no'])))
            ->with(['stops', 'parcels.category.translations', 'driver'])
            ->first();

        if (! $order) {
            return response()->json(['success' => false, 'error_code' => 'order_not_found', 'message' => 'No parcel with that number.'], 404);
        }

        return $this->ok(CourierCustomerPresenter::card($order));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->ok(CourierCustomerPresenter::detail($this->owned($request, $id)));
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:64'], 'note' => ['nullable', 'string', 'max:500']]);
        $order = $this->owned($request, $id);

        return $this->guard(function () use ($order, $data) {
            // What came from the app has to be one of the admin's reasons (older apps' fixed code still passes).
            $reason = $this->cancelReasons->resolveForCustomer($data['reason'] ?? null, $data['note'] ?? null);

            return CourierCustomerPresenter::detail(
                $this->orders->cancel($order, $reason['code'], CourierOrderService::CANCELLED_BY_CUSTOMER, $reason['note'])->load(['driver'])
            );
        });
    }

    /** The payment gateways switched on, each with the page the app opens to pay (the payment_method must be online). */
    public function paymentGateways(): JsonResponse
    {
        return $this->ok($this->payments->enabledGateways());
    }

    /** The reasons a customer can pick, in their language. */
    public function cancellationReasons(): JsonResponse
    {
        return $this->ok([
            'reasons' => $this->cancelReasons->payloads(),
            'reason_required' => $this->cancelReasons->required(),
        ]);
    }

    /**
     * "What will cancelling cost me?" before they commit: the fee, what comes back and where, and whether a free
     * window is still running. Nothing is changed.
     */
    public function cancellationQuote(Request $request, string $id): JsonResponse
    {
        $order = $this->owned($request, $id);
        $canCancel = CourierCustomerPresenter::canCancel($order);
        $fee = $canCancel ? $this->cancellationFees->feeFor($order) : 0.0;
        $paidFromWallet = $order->is_paid && in_array($order->payment_method, ['wallet', 'online'], true); // refunds go to the wallet either way
        $refund = ($canCancel && $paidFromWallet) ? round(max((float) $order->total_price - $fee, 0), 2) : 0.0;
        // A tip held with the fare always goes back in full, fee or no fee.
        $tipRefund = ($canCancel && $paidFromWallet && $order->tip_status === 'held') ? round((float) $order->tip_amount, 2) : 0.0;
        $refundTotal = round($refund + $tipRefund, 2);

        return $this->ok([
            'can_cancel' => $canCancel,
            'payment_method' => $order->payment_method,
            'total_paid' => $paidFromWallet ? (float) $order->total_price : 0.0,
            'fee' => $fee,
            'refund' => $refund,
            'tip_refund' => $tipRefund,
            'refund_total' => $refundTotal,
            'refund_to' => $refundTotal > 0 ? 'wallet' : null,
            'free_until' => $canCancel ? $this->cancellationFees->freeUntil($order)?->toIso8601String() : null,
            'reason_required' => $this->cancelReasons->required(),
        ]);
    }

    /** Post-delivery tip, paid from the wallet straight to the driver. */
    public function tip(Request $request, string $id): JsonResponse
    {
        $amount = (float) $request->validate(['amount' => ['required', 'numeric', 'min:0.01']])['amount'];
        $order = $this->owned($request, $id);

        return $this->guard(fn () => CourierCustomerPresenter::detail(
            $this->tips->payAfterDelivery($order, $request->user(), $amount)->load(['driver'])
        ));
    }

    /** What can go wrong, which reasons need photos, and the limits; the app translates the codes. */
    public function disputeReasons(): JsonResponse
    {
        return $this->ok([
            'enabled' => $this->disputes->enabled(),
            'window_days' => $this->disputes->windowDays(),
            'max_photos' => \Modules\Courier\Services\CourierDisputeService::MAX_PHOTOS,
            'reasons' => array_map(fn ($code) => [
                'code' => $code,
                'photos_required' => in_array($code, \Modules\Courier\Services\CourierDisputeService::PHOTO_REQUIRED, true),
                'note_required' => $code === 'other',
            ], \Modules\Courier\Services\CourierDisputeService::REASONS),
        ]);
    }

    /**
     * Report a problem with a delivered job.
     *
     * @bodyParam reason string required damaged | not_received | wrong_charge | driver_conduct | other
     * @bodyParam note string
     * @bodyParam photos file[] Up to 4 images (required for "damaged").
     */
    public function dispute(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:'.\Modules\Courier\Services\CourierDisputeService::MAX_PHOTOS],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);
        $order = $this->owned($request, $id);

        return $this->guard(function () use ($request, $order, $data) {
            $this->disputes->report($order, $request->user(), $data['reason'], $data['note'] ?? null, $request->file('photos', []));

            return CourierCustomerPresenter::detail($order->fresh(['stops', 'parcels', 'driver', 'rating']));
        });
    }

    public function rate(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
            'tags' => ['nullable', 'array', 'max:8'],
            'tags.*' => ['string', 'max:40'],
        ]);
        $order = $this->owned($request, $id);

        return $this->guard(function () use ($request, $order, $data) {
            $this->ratings->rate($order, $request->user(), (int) $data['rating'], $data['comment'] ?? null, $data['tags'] ?? []);

            return CourierCustomerPresenter::detail($order->fresh(['stops', 'parcels', 'driver', 'rating']));
        });
    }

    public function skipRating(Request $request, string $id): JsonResponse
    {
        $order = $this->owned($request, $id);

        return $this->guard(function () use ($request, $order) {
            $this->ratings->skip($order, $request->user());

            return CourierCustomerPresenter::detail($order->fresh(['stops', 'parcels', 'driver', 'rating']));
        });
    }

    // ---- helpers ---------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $withPayment): array
    {
        $rules = [
            'service_level' => ['required', 'in:standard,express,scheduled'],
            'scheduled_at' => ['nullable', 'date', 'after:now', 'required_if:service_level,scheduled'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'promo_code' => ['nullable', 'string', 'max:40'],
        ] + CourierJobRules::stopsAndParcels();

        if ($withPayment) {
            $rules += [
                'payment_method' => ['required', 'in:cash,wallet,online'],
                'payer' => ['nullable', 'in:sender,recipient'],
                'client_token' => ['required', 'string', 'max:64'],
                'require_delivery_code' => ['boolean'],
                'tip_amount' => ['nullable', 'numeric', 'min:0'],
            ];
        }

        return $request->validate($rules);
    }

    /**
     * Resolve the service zone from the first pickup. Outside every zone there are no drivers, so
     * refuse up front (unless the admin turned the restriction off).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withZone(array $data): array
    {
        $pickup = collect($data['stops'])->firstWhere('type', 'pickup');
        $zoneId = $pickup ? $this->zones->zoneIdFor((float) $pickup['latitude'], (float) $pickup['longitude']) : null;

        if (! $zoneId && $this->settings->bool('courier_require_service_zone', true)) {
            throw new CourierException('outside_service_area', 'Sorry, we do not deliver from that pickup location yet.');
        }

        return ['zone_id' => $zoneId] + $data;
    }

    /** The least a standard delivery can cost: the cheapest active rule's fare, never below its minimum fare. */
    private function cheapestDelivery(): float
    {
        $fares = \Modules\Courier\Models\CourierPricingRule::query()
            ->where('active', true)->where('service_level', 'standard')
            ->get(['base_fare', 'min_fare'])
            ->map(fn ($r) => max((float) $r->base_fare, (float) $r->min_fare));

        return (float) ($fares->min() ?? 0);
    }

    private function owned(Request $request, string $id): CourierOrder
    {
        return CourierOrder::query()
            ->where('user_id', $request->user()->id)
            ->with(['stops', 'parcels', 'driver'])
            ->findOrFail($id);
    }

    private function ok(mixed $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data]);
    }

    private function guard(\Closure $callback): JsonResponse
    {
        try {
            return $this->ok($callback());
        } catch (CourierException $e) {
            return response()->json(['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }
    }
}
