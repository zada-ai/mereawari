<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Services\FoodDriverEligibilityService;
use Modules\FoodDelivery\Services\FoodOrderAdminDetailPresenter;
use Modules\FoodDelivery\Services\FoodOrderInvoicePresenter;
use Modules\FoodDelivery\Services\FoodOrderService;
use Modules\FoodDelivery\Services\FoodTripService;

/**
 * @group Food-Admin-Orders
 *
 * Admin order list, detail, status transitions, driver assignment, and sales CSV export.
 */
class FoodOrderController extends Controller
{
    /**
     * FoodOrderController constructor.
     *
     * @param  FoodTripService  $trips
     * @param  FoodDriverEligibilityService  $eligibility
     * @param  FoodOrderService  $orders
     */
    public function __construct(
        private readonly FoodTripService $trips,
        private readonly FoodDriverEligibilityService $eligibility,
        private readonly FoodOrderService $orders,
        private readonly FoodOrderInvoicePresenter $invoices,
        private readonly FoodOrderAdminDetailPresenter $detail,
    ) {
    }

    /**
     * Render the food orders admin list Inertia page with status filter options.
     */
    public function index(): Response
    {
        return Inertia::render('food-delivery/admin/orders/index', [
            'statuses' => collect(FoodOrderStatus::cases())->map(fn ($status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])->values(),
        ]);
    }

    /**
     * Return a filtered, paginated JSON list of orders for the admin table.
     */
    public function list(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 20), 1), 50);

        $orders = FoodOrder::query()
            ->with([
                'store:id,name',
                'user:id,name,mobile',
            ])
            ->when(
                $request->filled('order_type'),
                fn ($q) => $q->where('order_type', $request->query('order_type')),
                fn ($q) => $q // all order types for admin support
            )
            ->where('status', '!=', FoodOrderStatus::PendingPayment)
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('order_no', 'like', '%'.$search.'%')
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$search.'%')->orWhere('mobile', 'like', '%'.$search.'%'))
                        ->orWhereHas('store', fn ($store) => $store->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->latest()
            ->paginate($perPage);

        $requestIds = $orders->getCollection()->pluck('request_id')->filter()->values();
        $driversByRequest = [];

        if ($requestIds->isNotEmpty()) {
            $driversByRequest = \App\Models\Request\Request::query()
                ->whereIn('id', $requestIds)
                ->with('driverDetail:id,name,mobile')
                ->get()
                ->keyBy('id');
        }

        $orders->getCollection()->transform(function (FoodOrder $order) use ($driversByRequest) {
            $trip = $order->request_id ? ($driversByRequest[$order->request_id] ?? null) : null;

            return [
                'id' => $order->id,
                'order_no' => $order->order_no,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'order_type' => $order->order_type?->value ?? (string) $order->order_type,
                'total_price' => (float) $order->total_price,
                'delivery_fee' => (float) $order->delivery_fee,
                'created_at' => $order->created_at?->toDateTimeString(),
                'store' => $order->store ? ['id' => $order->store->id, 'name' => $order->store->name] : null,
                'customer' => $order->user ? ['name' => $order->user->name, 'mobile' => $order->user->mobile] : null,
                'request_id' => $order->request_id,
                'driver' => $trip?->driverDetail ? [
                    'id' => $trip->driverDetail->id,
                    'name' => $trip->driverDetail->name,
                    'mobile' => $trip->driverDetail->mobile,
                ] : null,
                'can_download_customer_invoice' => $this->invoices->canDownloadCustomerInvoice($order),
                'can_download_driver_invoice' => $this->invoices->canDownloadDriverInvoice($order, $trip),
                'view_url' => route('food-delivery.admin.orders.view', $order->id),
            ];
        });

        return response()->json($orders);
    }

    /**
     * Render the admin Inertia order detail page (food-native ride-view parity).
     */
    public function viewDetails(string $id): Response
    {
        $order = FoodOrder::query()
            ->with(['store', 'user', 'items.menuItem'])
            ->findOrFail($id);

        $trip = $order->request_id
            ? \App\Models\Request\Request::query()
                ->with(['driverDetail', 'requestBill'])
                ->find($order->request_id)
            : null;

        $canCustomerInvoice = $this->invoices->canDownloadCustomerInvoice($order);
        $canDriverInvoice = $this->invoices->canDownloadDriverInvoice($order, $trip);
        $tz = $this->detail->timezone($trip);
        $driver = $trip?->driverDetail;
        $bill = $trip?->requestBill;

        return Inertia::render('food-delivery/admin/orders/show', [
            'order' => [
                'id' => $order->id,
                'order_no' => $order->order_no,
                'status' => $order->status?->value ?? (string) $order->status,
                'status_label' => $order->status?->label() ?? (string) $order->status,
                'order_type' => $order->order_type?->value ?? (string) $order->order_type,
                'order_channel' => $order->order_channel?->value ?? (string) $order->order_channel,
                'table_number' => $order->table_number,
                'customer_name' => $order->customer_name,
                'customer_mobile' => $order->customer_mobile,
                'delivery_address' => $order->delivery_address,
                'delivery_lat' => $order->delivery_lat,
                'delivery_lng' => $order->delivery_lng,
                'base_price' => (float) $order->base_price,
                'delivery_fee' => (float) $order->delivery_fee,
                'service_tax' => (float) $order->service_tax,
                'convenience_fee' => (float) $order->convenience_fee,
                'discount' => (float) ($order->discount ?? 0),
                'promo_discount_amount' => (float) ($order->promo_discount_amount ?? 0),
                'offer_discount_amount' => (float) ($order->offer_discount_amount ?? 0),
                'total_price' => (float) $order->total_price,
                'store_price' => (float) ($order->store_price ?? 0),
                'store_net_amount' => (float) ($order->store_net_amount ?? 0),
                'admin_commission_amount' => (float) ($order->admin_commission_amount ?? 0),
                'delivery_fee_driver_amount' => (float) ($order->delivery_fee_driver_amount ?? 0),
                'delivery_fee_platform_amount' => (float) ($order->delivery_fee_platform_amount ?? 0),
                'payment_opt' => $order->payment_opt,
                'payment_method' => $order->payment_method?->value ?? (string) $order->payment_method,
                'is_paid' => (bool) $order->is_paid,
                'notes' => $order->notes,
                'cancellation_reason_code' => $order->cancellation_reason_code,
                'cancelled_at' => $this->detail->fmt($order->cancelled_at, $tz),
                'created_at' => $this->detail->fmt($order->created_at, $tz),
                'settlement_finalized_at' => $this->detail->fmt($order->settlement_finalized_at, $tz),
                'request_id' => $order->request_id,
                'store' => $order->store ? [
                    'id' => $order->store->id,
                    'name' => $order->store->name,
                    'phone' => $order->store->phone,
                    'address' => $order->store->address,
                    'email' => $order->store->email,
                    'delivery_fee_type' => $order->store->delivery_fee_type,
                ] : null,
                'user' => $order->user ? [
                    'id' => $order->user->id,
                    'name' => $order->user->name,
                    'mobile' => $order->user->mobile,
                    'email' => $order->user->email,
                ] : null,
                'items' => $order->items->map(fn ($line) => [
                    'id' => $line->id,
                    'name' => $line->menuItem?->name ?? 'Item',
                    'quantity' => (int) $line->quantity,
                    'unit_price' => (float) ($line->base_price ?? 0),
                    'line_total' => (float) ($line->price ?? 0),
                    'notes' => null,
                ])->values(),
            ],
            'trip' => $trip ? [
                'id' => $trip->id,
                'request_number' => $trip->request_number,
                'transport_type' => $trip->transport_type,
                'is_completed' => (bool) $trip->is_completed,
                'is_cancelled' => (bool) $trip->is_cancelled,
                'is_paid' => (bool) $trip->is_paid,
                'is_driver_started' => (bool) $trip->is_driver_started,
                'is_driver_arrived' => (bool) $trip->is_driver_arrived,
                'is_trip_start' => (bool) $trip->is_trip_start,
                'ride_otp' => $trip->ride_otp,
                'payment_opt' => $trip->payment_opt,
                'pick_address' => $trip->pick_address,
                'drop_address' => $trip->drop_address,
                'pick_lat' => $trip->pick_lat,
                'pick_lng' => $trip->pick_lng,
                'drop_lat' => $trip->drop_lat,
                'drop_lng' => $trip->drop_lng,
                'total_distance' => $trip->total_distance,
                'total_time' => $trip->total_time,
                'accepted_at' => $this->detail->fmt($trip->accepted_at, $tz),
                'arrived_at' => $this->detail->fmt($trip->arrived_at, $tz),
                'trip_start_time' => $trip->is_trip_start
                    ? $this->detail->fmt($trip->trip_start_time, $tz)
                    : null,
                'completed_at' => $this->detail->fmt($trip->completed_at, $tz),
                'cancelled_at' => $this->detail->fmt($trip->cancelled_at, $tz),
                'created_at' => $this->detail->fmt($trip->created_at, $tz),
                'currency_symbol' => $trip->requested_currency_symbol ?? get_settings('currency_symbol'),
                'status_label' => $this->tripStatusLabel($trip),
                'timezone' => $tz,
                'driver' => $driver ? [
                    'id' => $driver->id,
                    'name' => $driver->name,
                    'mobile' => $driver->mobile,
                    'email' => $driver->email,
                    'car_number' => $driver->car_number,
                    'car_color' => $driver->car_color,
                    'vehicle_type_name' => $driver->vehicle_type_name,
                    'car_make_name' => $driver->car_make_name,
                    'car_model_name' => $driver->car_model_name,
                    'rating' => $driver->rating,
                    'is_subscribed' => (bool) $driver->is_subscribed,
                ] : null,
                'bill' => $bill ? [
                    'total_amount' => (float) ($bill->total_amount ?? 0),
                    'base_price' => (float) ($bill->base_price ?? 0),
                    'driver_commision' => (float) ($bill->driver_commision ?? 0),
                    'admin_commision' => (float) ($bill->admin_commision ?? $bill->admin_commission ?? 0),
                    'admin_commision_with_tax' => (float) ($bill->admin_commision_with_tax ?? 0),
                    'admin_commission_from_driver' => (float) ($bill->admin_commission_from_driver ?? 0),
                    'service_tax' => (float) ($bill->service_tax ?? 0),
                    'promo_discount' => (float) ($bill->promo_discount ?? 0),
                    'tips' => (float) ($bill->tips ?? $bill->driver_total_tips ?? 0),
                    'total_distance' => (float) ($bill->total_distance ?? 0),
                    'total_time' => (float) ($bill->total_time ?? 0),
                ] : null,
                'track_url' => (! $trip->is_completed && ! $trip->is_cancelled)
                    ? url('/track/request/'.$trip->id)
                    : null,
            ] : null,
            'timeline' => $this->detail->timeline($order, $trip),
            'earnings' => $this->detail->earningsSplit($order, $trip, $driver),
            'applied_settings' => $this->detail->appliedSettings($order, $trip, $driver),
            'actions' => array_merge($this->invoices->actionFlags($order), [
                'can_download_customer_invoice' => $canCustomerInvoice,
                'can_download_driver_invoice' => $canDriverInvoice,
                'customer_invoice_url' => $canCustomerInvoice
                    ? route('food-delivery.admin.orders.download-invoice', ['id' => $order->id, 'invoice_type' => 'user'])
                    : null,
                'driver_invoice_url' => $canDriverInvoice
                    ? route('food-delivery.admin.orders.download-invoice', ['id' => $order->id, 'invoice_type' => 'driver'])
                    : null,
            ]),
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * HTML/print invoice for customer (user) or driver — taxi admin parity.
     */
    public function downloadInvoice(string $id, Request $request)
    {
        $invoiceType = (string) $request->query('invoice_type', 'user');
        $order = FoodOrder::query()
            ->with(['store', 'user', 'items.menuItem'])
            ->findOrFail($id);

        $trip = $order->request_id
            ? \App\Models\Request\Request::query()
                ->with(['driverDetail', 'requestBill'])
                ->find($order->request_id)
            : null;

        if ($invoiceType === 'user') {
            if (! $this->invoices->canDownloadCustomerInvoice($order)) {
                return response()->json(['error' => 'Customer invoice is only available for completed delivery orders.'], 422);
            }
            [$logo, $invoice] = $this->invoices->branding();
            $data = $this->invoices->build($order, $trip);

            return view('food-delivery.invoices.customer', compact('data', 'logo', 'invoice'));
        }

        if ($invoiceType === 'driver') {
            if (! $this->invoices->canDownloadDriverInvoice($order, $trip)) {
                return response()->json(['error' => 'Driver invoice requires a completed food delivery trip.'], 422);
            }
            [$logo, $invoice] = $this->invoices->branding();
            $data = $this->invoices->build($order, $trip);

            return view('food-delivery.invoices.driver', compact('data', 'logo', 'invoice'));
        }

        return response()->json(['error' => 'Invalid invoice type'], 400);
    }

    /**
     * Return JSON detail for a single order including trip/driver when linked.
     */
    public function show(string $id): JsonResponse
    {
        $order = FoodOrder::query()
            ->with(['store', 'user', 'items.menuItem'])
            ->findOrFail($id);

        $trip = $order->request_id
            ? \App\Models\Request\Request::query()->with('driverDetail')->find($order->request_id)
            : null;

        return response()->json([
            'order' => $order,
            'trip' => $trip,
        ]);
    }

    /**
     * Return eligible drivers for manual assignment (search + COD eligibility filter).
     */
    public function eligibleDrivers(Request $request): JsonResponse
    {
        $search = (string) $request->query('search', '');
        $orderId = (string) $request->query('order_id', '');
        $isCodOrder = false;

        if ($orderId !== '') {
            $order = FoodOrder::query()->find($orderId);
            $isCodOrder = $order && (int) $order->payment_opt === \App\Base\Constants\Taxi\PaymentType::CASH;
        }

        $codEligibility = app(\Modules\FoodDelivery\Services\DriverCodEligibilityService::class);

        $drivers = Driver::query()
            ->where('active', 1)
            ->where('approve', 1)
            ->whereIn('transport_type', ['delivery', 'both'])
            ->where('accepts_food_delivery', true)
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('mobile', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->limit(40)
            ->get()
            ->filter(fn (Driver $driver) => $this->eligibility->isDriverEligible($driver))
            ->filter(function (Driver $driver) use ($isCodOrder, $codEligibility) {
                if (! $isCodOrder) {
                    return true;
                }

                return $codEligibility->canAcceptCod($driver);
            })
            ->map(fn (Driver $driver) => [
                'id' => $driver->id,
                'name' => $driver->name,
                'mobile' => $driver->mobile,
            ])
            ->values();

        return response()->json(['drivers' => $drivers]);
    }

    /**
     * Manually assign a driver to an order trip.
     */
    public function assignDriver(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'driver_id' => ['required'],
        ]);

        $driverId = (string) $validated['driver_id'];

        if ($driverId === '') {
            return response()->json([
                'success' => false,
                'message' => 'The driver id field is required.',
            ], 422);
        }

        $order = FoodOrder::query()->findOrFail($id);
        $this->ensureAssignDriverAllowed($order);
        $order = $this->trips->assignDriver($order, $driverId);

        return response()->json(['success' => true, 'order' => $order]);
    }

    /**
     * Unassign the current driver from an order trip.
     */
    public function unassignDriver(string $id): JsonResponse
    {
        $order = FoodOrder::query()->findOrFail($id);
        $this->ensureUnassignDriverAllowed($order);
        $order = $this->trips->unassignDriver($order);

        return response()->json(['success' => true, 'order' => $order]);
    }

    /**
     * Redispatch an order after releasing the current driver assignment.
     */
    public function redispatch(string $id): JsonResponse
    {
        $order = FoodOrder::query()->findOrFail($id);
        $this->ensureRedispatchAllowed($order);
        $order = $this->trips->redispatchAfterDriverRelease($order, 'admin_redispatch', 'Admin redispatch');

        return response()->json(['success' => true, 'order' => $order]);
    }

    /**
     * Normalize order status to FoodOrderStatus enum.
     */
    private function resolveStatus(FoodOrder $order): FoodOrderStatus
    {
        return $order->status instanceof FoodOrderStatus
            ? $order->status
            : FoodOrderStatus::from($order->status);
    }

    /**
     * Abort unless the order status allows admin driver assignment.
     */
    private function ensureAssignDriverAllowed(FoodOrder $order): void
    {
        $status = $this->resolveStatus($order);

        if ($status->isTerminal()) {
            abort(422, 'Driver actions are not available for completed or cancelled orders.');
        }

        if (! in_array($status, [FoodOrderStatus::ReadyForPickup, FoodOrderStatus::DriverAssigned], true)) {
            abort(422, 'Driver can only be assigned when the order is ready for pickup.');
        }
    }

    /**
     * Abort unless the order has an active trip that can be unassigned.
     */
    private function ensureUnassignDriverAllowed(FoodOrder $order): void
    {
        $this->ensureAssignDriverAllowed($order);

        if (! $order->request_id) {
            abort(422, 'This order has no active trip to unassign.');
        }
    }

    /**
     * Abort unless the order status allows admin redispatch.
     */
    private function ensureRedispatchAllowed(FoodOrder $order): void
    {
        $status = $this->resolveStatus($order);

        if ($status->isTerminal()) {
            abort(422, 'Redispatch is not available for completed or cancelled orders.');
        }

        if (! in_array($status, [
            FoodOrderStatus::ReadyForPickup,
            FoodOrderStatus::DriverAssigned,
        ], true)) {
            abort(422, 'Redispatch is only available when the order is ready for pickup or a driver is assigned (before pickup).');
        }
    }

    /**
     * Accept a placed order on behalf of the store (admin override).
     */
    public function accept(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $order = FoodOrder::query()->with('store')->findOrFail($id);
        $store = $order->store;
        if (! $store) {
            return response()->json(['alertMessage' => 'Order store not found.'], 422);
        }

        $order = $this->orders->accept($store, $id);
        $this->applyAuditNote($order, $validated['note'] ?? null, 'accept');

        return response()->json([
            'successMessage' => 'Order accepted.',
            'order' => $this->orderStatusPayload($order->fresh()),
        ]);
    }

    /**
     * Mark an accepted order as preparing (admin override).
     */
    public function markPreparing(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $order = FoodOrder::query()->with('store')->findOrFail($id);
        $store = $order->store;
        if (! $store) {
            return response()->json(['alertMessage' => 'Order store not found.'], 422);
        }

        $order = $this->orders->markPreparing($store, $id);
        $this->applyAuditNote($order, $validated['note'] ?? null, 'mark_preparing');

        return response()->json([
            'successMessage' => 'Order marked as preparing.',
            'order' => $this->orderStatusPayload($order->fresh()),
        ]);
    }

    /**
     * Mark an order ready for pickup (admin override).
     */
    public function markReady(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $order = FoodOrder::query()->with('store')->findOrFail($id);
        $store = $order->store;
        if (! $store) {
            return response()->json(['alertMessage' => 'Order store not found.'], 422);
        }

        $order = $this->orders->markReady($store, $id);
        $this->applyAuditNote($order, $validated['note'] ?? null, 'mark_ready');

        return response()->json([
            'successMessage' => 'Order marked ready for pickup.',
            'order' => $this->orderStatusPayload($order->fresh()),
        ]);
    }

    /**
     * Cancel an order as admin (runs cancellation/refund flow).
     */
    public function cancel(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
            'reason_code' => ['nullable', 'string', 'max:100'],
        ]);

        $order = FoodOrder::query()->findOrFail($id);

        if ($order->status?->isCancelled()) {
            return response()->json([
                'alertMessage' => 'Order is already cancelled.',
            ], 422);
        }

        if ($order->status?->isTerminal()) {
            return response()->json([
                'alertMessage' => 'Completed orders cannot be cancelled.',
            ], 422);
        }

        $order = app(\Modules\FoodDelivery\Services\FoodCancellationService::class)->executeCancel(
            $order,
            \Modules\FoodDelivery\Services\FoodOrderRefundService::CANCELLED_BY_ADMIN,
            FoodOrderStatus::CancelledByAdmin,
            $validated['reason_code'] ?? 'admin_override',
            $validated['reason'] ?? 'Cancelled by admin'
        );

        return response()->json([
            'successMessage' => 'Order cancelled.',
            'order' => [
                'id' => $order->id,
                'status' => $order->status?->value,
                'status_label' => $order->status?->label(),
            ],
        ]);
    }

    /**
     * Legacy sales CSV route — redirect to the Reports hub (orders tab).
     */
    public function salesReportCsv(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $params = array_filter([
            'type' => 'orders',
            'preset' => 'custom',
            'date_from' => $validated['date_from'] ?? null,
            'date_to' => $validated['date_to'] ?? null,
        ]);

        return redirect()->route('food-delivery.admin.reports.index', $params);
    }

    /**
     * Append an optional admin audit note to the order notes field.
     */
    private function applyAuditNote(FoodOrder $order, ?string $note, string $action): void
    {
        if (blank($note)) {
            return;
        }

        $line = sprintf(
            '[Admin %s %s] %s',
            $action,
            now()->toDateTimeString(),
            trim($note)
        );

        $existing = trim((string) $order->notes);
        $order->update([
            'notes' => $existing === '' ? $line : $existing."\n".$line,
        ]);
    }

    /**
     * Minimal status payload returned after admin status mutations.
     *
     * @return array{id: string, status: string|null, status_label: string|null}
     */
    private function orderStatusPayload(FoodOrder $order): array
    {
        return [
            'id' => $order->id,
            'status' => $order->status?->value,
            'status_label' => $order->status?->label(),
        ];
    }

    /**
     * Human-readable trip lifecycle label for the food order detail page.
     */
    private function tripStatusLabel(\App\Models\Request\Request $trip): string
    {
        if ($trip->is_cancelled) {
            return 'Cancelled';
        }
        if ($trip->is_completed) {
            return 'Completed';
        }
        if ($trip->is_trip_start) {
            return 'On the way to customer';
        }
        if ($trip->is_driver_arrived) {
            return 'Arrived at store';
        }
        if ($trip->is_driver_started) {
            return 'Driver en route to store';
        }
        if ($trip->driver_id) {
            return 'Driver assigned';
        }

        return 'Searching / pending';
    }
}
