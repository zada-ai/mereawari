<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Driver;
use App\Models\Admin\VehicleType;
use App\Models\Admin\Zone;
use App\Models\User;
use App\Services\Maps\MapProviderFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Enums\CourierOrderChannel;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierCodPayoutService;
use Modules\Courier\Services\CourierDriverEligibilityService;
use Modules\Courier\Services\CourierPartialRefundService;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierReturnService;
use Modules\Courier\Services\CourierQuoteService;
use Modules\Courier\Services\CourierSettingsService;
use Modules\Courier\Support\CourierJobRules;

/**
 * @group Courier-Admin-Orders
 *
 * Dispatcher view of courier jobs: browse, create on behalf of a sender, quote, assign, cancel.
 */
class CourierOrderController extends Controller
{
    public function __construct(
        private readonly CourierOrderService $orders,
        private readonly CourierQuoteService $quotes,
        private readonly CourierPoolService $pool,
        private readonly CourierDriverEligibilityService $eligibility,
        private readonly CourierSettingsService $settings,
        private readonly CourierCodPayoutService $payouts,
        private readonly CourierPartialRefundService $partialRefunds,
    ) {
    }

    public function index(): Response
    {
        return Inertia::render('courier/admin/orders/index', ['app_for' => env('APP_FOR')] + $this->portal());
    }

    public function list(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('limit', 10), 1), 100);

        $filters = $request->validate([
            'channel' => ['nullable', 'in:'.implode(',', CourierOrderChannel::values())],
            'payment_method' => ['nullable', 'in:cash,wallet,online'],
            'cod' => ['nullable', 'in:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        // Everything except the status, so the tab counts reflect the same filters as the list.
        $base = CourierOrder::query()
            ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('channel', $channel))
            ->when($filters['payment_method'] ?? null, fn ($q, $method) => $q->where('payment_method', $method))
            ->when($filters['cod'] ?? null, fn ($q) => $q->where('cod_amount', '>', 0))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('order_no', 'like', '%'.$search.'%')
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$search.'%')->orWhere('mobile', 'like', '%'.$search.'%'))
                        ->orWhereHas('stops', fn ($s) => $s->where('contact_name', 'like', '%'.$search.'%')->orWhere('contact_mobile', 'like', '%'.$search.'%'));
                });
            });

        $counts = (clone $base)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $inFlight = ['placed', 'pooled', 'assigned', 'in_progress'];
        $tabs = [
            'all' => (int) $counts->sum(),
            'active' => (int) $counts->only($inFlight)->sum(),
            'completed' => (int) ($counts['completed'] ?? 0),
            'cancelled' => (int) ($counts['cancelled'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0),
        ];

        $orders = (clone $base)
            ->with(['user:id,name,mobile', 'driver:id,name,mobile'])
            ->withCount(['stops', 'parcels'])
            // "active" is every status that is still in flight; any other value is one exact status.
            ->when($request->query('status'), fn ($q, $status) => $status === 'active'
                ? $q->whereIn('status', $inFlight)
                : $q->where('status', $status))
            ->latest()
            ->paginate($perPage);

        $orders->getCollection()->transform(fn (CourierOrder $o) => [
            'id' => $o->id,
            'order_no' => $o->order_no,
            'status' => $o->status,
            'channel' => $o->channel,
            'service_level' => $o->service_level,
            'total_price' => (float) $o->total_price,
            'driver_amount' => (float) $o->driver_amount,
            'cod_amount' => (float) $o->cod_amount,
            'is_return' => $o->isReturnJob(),
            'stops_count' => $o->stops_count,
            'parcels_count' => $o->parcels_count,
            'created_at' => $o->created_at?->toDateTimeString(),
            'customer' => $o->user ? ['name' => $o->user->name, 'mobile' => $o->user->mobile] : null,
            'driver' => $o->driver ? ['id' => $o->driver->id, 'name' => $o->driver->name, 'mobile' => $o->driver->mobile] : null,
        ]);

        return response()->json(['results' => $orders->items(), 'paginator' => $orders, 'tabs' => $tabs]);
    }

    public function create(): Response
    {
        return Inertia::render('courier/admin/orders/create', [
            'zones' => Zone::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'vehicle_types' => VehicleType::query()->orderBy('name')->get(['id', 'name']),
            'pod_defaults' => $this->settings->defaultPodRequirements(),
            'app_for' => env('APP_FOR'),
        ] + $this->portal());
    }

    public function show(string $id): Response
    {
        $order = CourierOrder::query()
            ->with(['user:id,name,mobile', 'driver:id,name,mobile', 'stops.proofs', 'parcels.sizeTier:id,name', 'parcels.category.translations', 'rating', 'claimHistory', 'returnOf:id,order_no', 'returnJobs'])
            ->findOrFail($id);

        return Inertia::render('courier/admin/orders/show', [
            'order' => $this->detail($order),
            'app_for' => env('APP_FOR'),
        ] + $this->portal());
    }

    /**
     * The printable customer invoice (?type=user, the default) or the driver's statement (?type=driver) for a delivered job.
     */
    public function invoice(Request $request, string $id)
    {
        $order = CourierOrder::query()->with(['user', 'driver', 'stops', 'parcels.category.translations', 'returnOf:id,order_no'])->findOrFail($id);
        $invoices = app(\Modules\Courier\Services\CourierInvoicePresenter::class);
        $type = (string) $request->query('type', 'user');

        if (! in_array($type, ['user', 'driver'], true)) {
            return response()->json(['error' => 'Invalid invoice type'], 400);
        }
        $allowed = $type === 'driver' ? $invoices->canDownloadDriverInvoice($order) : $invoices->canDownloadCustomerInvoice($order);
        if (! $allowed) {
            return response()->json(['error' => $type === 'driver'
                ? 'A driver statement is only available for delivered jobs that had a driver.'
                : 'An invoice is only available once the job is delivered.'], 422);
        }

        [$logo, $invoice] = $invoices->branding();
        $data = $invoices->build($order);

        return view($type === 'driver' ? 'courier::invoices.driver' : 'courier::invoices.customer', compact('data', 'logo', 'invoice'));
    }

    /** Price a draft job without saving it. */
    public function quote(Request $request): JsonResponse
    {
        $data = $this->validateJob($request);

        try {
            $quote = $this->quotes->quote($this->quoteInput($data));
        } catch (CourierException $e) {
            return $this->domainError($e);
        }

        return response()->json(['quote' => $quote]);
    }

    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $data = $this->validateJob($request);
        $driver = null;

        if (($data['dispatch'] ?? 'pool') === 'assign') {
            $request->validate(['driver_id' => ['required', 'integer']]);
            $driver = Driver::query()->findOrFail($request->integer('driver_id'));
            if (! $this->eligibility->isDriverEligible($driver)) {
                return $this->domainError(CourierException::notEligible());
            }
        }

        try {
            $order = $this->orders->create($data + [
                'channel' => CourierOrderChannel::Dispatcher->value,
                'created_by_admin_id' => auth()->id(),
                'dispatch_mode' => $driver ? 'assigned' : 'pool',
            ]);

            if ($driver) {
                $order = $this->pool->assign($order, $driver);
            }
        } catch (CourierException $e) {
            return $this->domainError($e);
        }

        return response()->json([
            'successMessage' => 'Courier job '.$order->order_no.' created.',
            'order_id' => $order->id,
        ]);
    }

    public function eligibleDrivers(Request $request): JsonResponse
    {
        $search = (string) $request->query('search', '');

        $drivers = Driver::query()
            ->where('active', 1)
            ->where('approve', 1)
            ->whereIn('transport_type', ['delivery', 'both'])
            ->where('accepts_courier_delivery', true)
            ->when($search !== '', fn ($q) => $q->where(fn ($i) => $i->where('name', 'like', '%'.$search.'%')->orWhere('mobile', 'like', '%'.$search.'%')))
            ->orderBy('name')
            ->limit(40)
            ->get()
            ->filter(fn (Driver $d) => $this->eligibility->isDriverEligible($d))
            ->map(fn (Driver $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'mobile' => $d->mobile,
                'active_jobs' => $this->eligibility->activeJobCount($d),
                'has_capacity' => $this->eligibility->hasCapacity($d),
            ])
            ->values();

        return response()->json(['drivers' => $drivers]);
    }

    /**
     * Address -> coordinates for the job form. Goes through the configured map provider; lives
     * here (session auth) because the /api/v1/map proxy needs a bearer token the admin page lacks.
     */
    public function geocode(Request $request): JsonResponse
    {
        $address = $request->validate(['address' => ['required', 'string', 'min:3', 'max:500']])['address'];

        try {
            $place = MapProviderFactory::active()->geocode($address, null, null);
        } catch (\Throwable $e) {
            report($e);
            $place = null;
        }

        if (! $place || $place->lat === null || $place->lng === null) {
            return response()->json(['alertMessage' => 'Could not find that address. Enter the coordinates manually.'], 422);
        }

        return response()->json(['lat' => $place->lat, 'lng' => $place->lng, 'address' => $place->address]);
    }

    public function customers(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        if (mb_strlen($search) < 2) {
            return response()->json(['customers' => []]);
        }

        return response()->json(['customers' => User::query()
            ->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('mobile', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'mobile'])]);
    }

    public function assignDriver(Request $request, string $id): JsonResponse
    {
        $request->validate(['driver_id' => ['required', 'integer']]);
        $order = CourierOrder::query()->findOrFail($id);
        $driver = Driver::query()->findOrFail($request->integer('driver_id'));

        try {
            $this->pool->assign($order, $driver);
        } catch (CourierException $e) {
            return $this->domainError($e);
        }

        return response()->json(['successMessage' => 'Driver assigned.']);
    }

    public function unassignDriver(string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        try {
            $this->pool->unassign(CourierOrder::query()->findOrFail($id));
        } catch (CourierException $e) {
            return $this->domainError($e);
        }

        return response()->json(['successMessage' => 'Driver removed; the job is back in the pool.']);
    }

    public function markRefundPaid(Request $request, string $id): JsonResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'max:200']])['note'];

        return $this->payoutAction(fn (CourierOrder $o) => $this->partialRefunds->markPaidManually($o, $note), $id, 'Marked as refunded.');
    }

    public function withholdPayout(Request $request, string $id): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']])['reason'];

        return $this->payoutAction(fn (CourierOrder $o) => $this->payouts->withhold($o, $reason), $id, 'Payout withheld.');
    }

    public function resumePayout(string $id): JsonResponse
    {
        return $this->payoutAction(function (CourierOrder $o) {
            $resumed = $this->payouts->resume($o);
            $this->payouts->payIfDue($resumed); // due immediately: a walk-in stays manual, a wallet sender is paid now

            return $resumed;
        }, $id, 'Payout resumed.');
    }

    public function markPayoutPaid(Request $request, string $id): JsonResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'max:200']])['note'];

        return $this->payoutAction(fn (CourierOrder $o) => $this->payouts->markPaidManually($o, $note), $id, 'Marked as paid out.');
    }

    private function payoutAction(\Closure $action, string $id, string $success): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        try {
            $action(CourierOrder::query()->findOrFail($id));
        } catch (CourierException $e) {
            return $this->domainError($e);
        }

        return response()->json(['successMessage' => $success]);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:64']])['reason'] ?? null;

        try {
            // Admin panel and Dispatcher Pro share this endpoint: both are "a dispatcher cancelled it".
            $this->orders->cancel(CourierOrder::query()->findOrFail($id), $reason, CourierOrderService::CANCELLED_BY_DISPATCHER);
        } catch (CourierException $e) {
            return $this->domainError($e);
        }

        return response()->json(['successMessage' => 'Job cancelled.']);
    }

    // ---- helpers ---------------------------------------------------------------------------

    /**
     * The same order screens serve the admin panel and the Dispatcher Pro portal. The page uses
     * these to pick its layout and to build every URL, so it never links across portals.
     *
     * @return array{portal: string, base: string}
     */
    private function portal(): array
    {
        return request()->is('dispatcher-pro/*')
            ? ['portal' => 'dispatcher-pro', 'base' => '/dispatcher-pro/courier']
            : ['portal' => 'admin', 'base' => '/courier/admin'];
    }

    /** @return array<string, mixed> */
    private function validateJob(Request $request): array
    {
        return $request->validate([
            'user_id' => ['nullable', 'integer'],
            'zone_id' => ['nullable', 'string'],
            'vehicle_type_id' => ['nullable', 'string'],
            'service_level' => ['required', 'in:standard,express,scheduled'],
            'scheduled_at' => ['nullable', 'date', 'required_if:service_level,scheduled'],
            'payment_method' => ['nullable', 'in:cash,wallet'],
            'payer' => ['nullable', 'in:sender,recipient'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'dispatch' => ['nullable', 'in:pool,assign'],
            'pod_requirements' => ['nullable', 'array'],
            'pod_requirements.photo' => ['boolean'],
            'pod_requirements.otp' => ['boolean'],
            'pod_requirements.signature' => ['boolean'],
        ] + CourierJobRules::stopsAndParcels());
    }

    /** @param  array<string, mixed>  $data */
    private function quoteInput(array $data): array
    {
        return [
            'stops' => $data['stops'],
            'parcels' => $data['parcels'],
            'zone_id' => $data['zone_id'] ?? null,
            'vehicle_type_id' => $data['vehicle_type_id'] ?? null,
            'service_level' => $data['service_level'],
            'cod_amount' => collect($data['stops'])->sum(fn ($s) => (float) ($s['cod_amount'] ?? 0)),
        ];
    }

    /** Start a return by hand for a failed job the rules leave to a human (an "other" reason), or after a return that failed. */
    public function startReturn(string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        try {
            $job = app(CourierReturnService::class)->startManually(CourierOrder::query()->findOrFail($id));
        } catch (CourierException $e) {
            return $this->domainError($e);
        }

        return response()->json(['successMessage' => 'Return job '.$job->order_no.' created for the same driver.', 'return_job_id' => $job->id]);
    }

    /** Take the return fee off the sender (refunds it if it was paid from the wallet). */
    public function waiveReturnFee(string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        try {
            app(CourierReturnService::class)->waiveFee(CourierOrder::query()->findOrFail($id));
        } catch (CourierException $e) {
            return $this->domainError($e);
        }

        return response()->json(['successMessage' => 'Return fee waived.']);
    }

    /** Take a return fee that was left unpaid from the sender's wallet, now that it can cover it. */
    public function collectReturnFee(string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $collected = app(CourierReturnService::class)->collectDueFee(CourierOrder::query()->findOrFail($id));

        return $collected
            ? response()->json(['successMessage' => 'Return fee collected from the sender\'s wallet.'])
            : response()->json(['alertMessage' => 'The sender\'s wallet cannot cover the fee yet.'], 422);
    }

    private function domainError(CourierException $e): JsonResponse
    {
        return response()->json(['alertMessage' => $e->getMessage(), 'error_code' => $e->errorCode], $e->httpStatus);
    }

    /** @return array<string, mixed> */
    private function detail(CourierOrder $o): array
    {
        return [
            'id' => $o->id,
            'order_no' => $o->order_no,
            'status' => $o->status,
            'channel' => $o->channel,
            'dispatch_mode' => $o->dispatch_mode,
            'service_level' => $o->service_level,
            'scheduled_at' => $o->scheduled_at?->toDateTimeString(),
            'created_at' => $o->created_at?->toDateTimeString(),
            'claimed_at' => $o->claimed_at?->toDateTimeString(),
            'pool_expires_at' => $o->pool_expires_at?->toDateTimeString(),
            'customer' => $o->user ? ['id' => $o->user->id, 'name' => $o->user->name, 'mobile' => $o->user->mobile] : null,
            'driver' => $o->driver ? ['id' => $o->driver->id, 'name' => $o->driver->name, 'mobile' => $o->driver->mobile] : null,
            'distance_km' => (float) $o->distance_km,
            'pricing' => [
                'base_fare' => (float) $o->base_fare,
                'distance_fare' => (float) $o->distance_fare,
                'extra_stop_fare' => (float) $o->extra_stop_fare,
                'size_fare' => (float) $o->size_fare,
                'surcharge' => (float) $o->surcharge,
                'discount' => (float) $o->discount,
                'promo_code' => $o->promo_code,
                'service_tax' => (float) $o->service_tax,
                'total_price' => (float) $o->total_price,
                'driver_amount' => (float) $o->driver_amount,
                'platform_amount' => (float) $o->platform_amount,
            ],
            'cancellation' => $o->status === 'cancelled' ? [
                'by' => $o->cancelled_by,
                'reason_code' => $o->cancellation_reason_code,
                'reason_label' => app(\Modules\Courier\Services\CourierCancellationReasonService::class)->labelFor($o->cancellation_reason_code, 'en'),
                'note' => $o->cancellation_note,
                'fee' => (float) $o->cancellation_fee,
            ] : null,
            'tip' => ['amount' => (float) $o->tip_amount, 'status' => $o->tip_status],
            // Parcels sent back to the sender after a failed delivery.
            'return_of' => $o->isReturnJob() && $o->returnOf ? [
                'id' => $o->returnOf->id,
                'order_no' => $o->returnOf->order_no,
                'fee' => (float) $o->total_price,
                'fee_status' => $o->return_fee_status,
                'fee_due' => (float) $o->return_fee_due,
                'payment_method' => $o->payment_method,
                'can_waive' => $o->return_fee_status !== null && $o->return_fee_status !== 'waived'
                    && ! ($o->return_fee_status === 'cash' && $o->status === 'completed'),
                'can_collect' => $o->return_fee_status === 'unpaid',
            ] : null,
            'return_jobs' => $o->returnJobs->map(fn (CourierOrder $j) => [
                'id' => $j->id,
                'order_no' => $j->order_no,
                'status' => $j->status,
                'fee' => (float) $j->total_price,
                'fee_status' => $j->return_fee_status,
                'fee_due' => (float) $j->return_fee_due,
            ])->values(),
            'can_start_return' => ! $o->isReturnJob() && app(\Modules\Courier\Services\CourierReturnService::class)->canStartManually($o),
            'rating' => $o->rating ? [
                'stars' => $o->rating->rating,
                'comment' => $o->rating->comment,
                'tags' => $o->rating->tags ?? [],
                'skipped' => (bool) $o->rating->skipped,
                'at' => $o->rating->created_at?->toDateTimeString(),
            ] : null,
            'invoice' => [
                'customer_url' => app(\Modules\Courier\Services\CourierInvoicePresenter::class)->canDownloadCustomerInvoice($o)
                    ? "/courier/admin/orders/{$o->id}/invoice?type=user" : null,
                'driver_url' => app(\Modules\Courier\Services\CourierInvoicePresenter::class)->canDownloadDriverInvoice($o)
                    ? "/courier/admin/orders/{$o->id}/invoice?type=driver" : null,
            ],
            'payment_method' => $o->payment_method,
            'payer' => $o->payer,
            'is_paid' => (bool) $o->is_paid,
            'refunded' => \Modules\Courier\Support\CourierCustomerPresenter::refunded($o),
            'cod_amount' => (float) $o->cod_amount,
            'cod_collected' => (bool) $o->cod_collected,
            // Money posted after delivery: driver payout (wallet jobs) / cash owed (cash jobs). Null = pending.
            'settled_at' => $o->settled_at?->toDateTimeString(),
            'callout_fee' => (float) $o->callout_fee,
            'cancellation_fee' => (float) $o->cancellation_fee,
            'cancelled_by' => $o->cancelled_by,
            // Compensation when the job completed but some parcels did not arrive.
            'partial_refund' => ($o->partial_refund_status === null || $o->partial_refund_status === 'none') ? null : [
                'amount' => (float) $o->partial_refund_amount,
                'parcels' => (int) $o->partial_refund_parcels,
                'status' => $o->partial_refund_status,
                'refunded_at' => $o->partial_refunded_at?->toDateTimeString(),
                'note' => $o->partial_refund_note,
                'customer_has_wallet' => $o->user_id !== null,
            ],
            // Goods cash collected from recipients, owed on to the sender.
            'cod_payout' => $o->cod_payout_status === null ? null : [
                'amount' => (float) $o->cod_payout_amount,
                'status' => $o->cod_payout_status,
                'due_at' => $o->cod_payout_due_at?->toDateTimeString(),
                'paid_out_at' => $o->cod_paid_out_at?->toDateTimeString(),
                'note' => $o->cod_payout_note,
                'sender_has_wallet' => $o->user_id !== null,
            ],
            'pod_requirements' => $o->pod_requirements,
            'notes' => $o->notes,
            'can_cancel' => in_array($o->status, ['placed', 'pooled', 'assigned', 'in_progress'], true)
                && ! $o->stops->contains('status', 'completed'),
            'can_unassign' => in_array($o->status, ['assigned', 'in_progress'], true)
                && ! $o->stops->contains('status', 'completed'),
            'can_assign' => in_array($o->status, ['placed', 'pooled'], true),
            'stops' => $o->stops->map(fn ($s) => [
                'id' => $s->id,
                'type' => $s->type,
                'sequence' => $s->sequence,
                'driver_sequence' => $s->driver_sequence,
                'address' => $s->address,
                'latitude' => (float) $s->latitude,
                'longitude' => (float) $s->longitude,
                'contact_name' => $s->contact_name,
                'contact_mobile' => $s->contact_mobile,
                'instructions' => $s->instructions,
                'status' => $s->status,
                'otp' => $s->otp, // dispatchers share this with the recipient; never sent to drivers
                'cod_amount' => (float) $s->cod_amount,
                'arrived_at' => $s->arrived_at?->toDateTimeString(),
                'arrival_verified' => (bool) $s->arrival_verified,
                'arrival_distance_m' => $s->arrival_distance_m,
                'arrival_check' => $s->arrival_check,
                'completed_at' => $s->completed_at?->toDateTimeString(),
                'failure_reason_code' => $s->failure_reason_code,
                'proofs' => $s->proofs->map(fn ($p) => [
                    'type' => $p->type,
                    'verified' => (bool) $p->verified,
                    'file_url' => $p->file_path ? \Illuminate\Support\Facades\Storage::disk(config('filesystems.default'))->url($p->file_path) : null,
                    'captured_at' => $p->captured_at?->toDateTimeString(),
                ])->values(),
            ])->values(),
            'parcels' => $o->parcels->map(fn ($p) => [
                'id' => $p->id,
                'description' => $p->description,
                'weight_kg' => $p->weight_kg !== null ? (float) $p->weight_kg : null,
                'is_fragile' => (bool) $p->is_fragile,
                'size_tier' => $p->sizeTier?->name,
                'category' => $p->category?->translated('en')['name'] ?? null,
                'pickup_stop_id' => $p->pickup_stop_id,
                'dropoff_stop_id' => $p->dropoff_stop_id,
                'status' => $p->status,
            ])->values(),
            'history' => $o->claimHistory->sortByDesc('created_at')->map(fn ($h) => [
                'action' => $h->action,
                'driver_id' => $h->driver_id,
                'reason' => $h->reason,
                'penalty_amount' => (float) $h->penalty_amount,
                'created_at' => $h->created_at?->toDateTimeString(),
            ])->values(),
        ];
    }
}
