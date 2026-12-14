<?php

namespace Modules\Grocery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Driver;
use App\Models\Request\Request as RideRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Services\DriverCodEligibilityService;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Enums\GroceryPaymentMethod;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Grocery\Services\GroceryCancellationService;
use Modules\Grocery\Services\GroceryDriverEligibilityService;
use Modules\Grocery\Services\GroceryOrderAdminDetailPresenter;
use Modules\Grocery\Services\GroceryOrderInvoicePresenter;
use Modules\Grocery\Services\GroceryOrderRefundService;
use Modules\Grocery\Services\GroceryOrderService;
use Modules\Grocery\Services\GroceryTripService;

/**
 * @group Grocery-Admin-Orders
 *
 * Admin order list, detail, status transitions, and driver assignment. Mirrors
 * FoodDelivery's FoodOrderController.
 */
class GroceryOrderController extends Controller
{
    public function __construct(
        private readonly GroceryTripService $trips,
        private readonly GroceryDriverEligibilityService $eligibility,
        private readonly GroceryOrderService $orders,
        private readonly GroceryOrderAdminDetailPresenter $detail,
        private readonly GroceryOrderInvoicePresenter $invoices,
    ) {
    }

    public function index(): Response
    {
        return Inertia::render('grocery-delivery/admin/orders/index', [
            'app_for' => env('APP_FOR'),
            'statuses' => collect(GroceryOrderStatus::cases())->map(fn ($status) => [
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
        $perPage = min(max((int) $request->query('limit', $request->query('per_page', 20)), 1), 50);

        $orders = GroceryOrder::query()
            ->with(['store:id,name', 'user:id,name,mobile'])
            ->where('status', '!=', GroceryOrderStatus::PendingPayment)
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('store_id'), fn ($q, $storeId) => $q->where('grocery_store_id', $storeId))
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
            $driversByRequest = RideRequest::query()
                ->whereIn('id', $requestIds)
                ->with('driverDetail:id,name,mobile')
                ->get()
                ->keyBy('id');
        }

        $orders->getCollection()->transform(function (GroceryOrder $order) use ($driversByRequest) {
            $trip = $order->request_id ? ($driversByRequest[$order->request_id] ?? null) : null;

            return [
                'id' => $order->id,
                'order_no' => $order->order_no,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'channel' => $order->channel?->value ?? (string) $order->channel,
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
            ];
        });

        return response()->json(['results' => $orders->items(), 'paginator' => $orders]);
    }

    /**
     * Render the admin Inertia order detail page.
     */
    public function viewDetails(string $id): Response
    {
        $order = GroceryOrder::query()
            ->with(['store', 'user', 'items.product'])
            ->findOrFail($id);

        $trip = $order->request_id
            ? RideRequest::query()->with(['driverDetail', 'requestBill'])->find($order->request_id)
            : null;

        $tz = $this->detail->timezone($trip);
        $driver = $trip?->driverDetail;
        $bill = $trip?->requestBill;

        $canCustomerInvoice = $this->invoices->canDownloadCustomerInvoice($order);
        $canDriverInvoice = $this->invoices->canDownloadDriverInvoice($order, $trip);

        return Inertia::render('grocery-delivery/admin/orders/show', [
            'order' => [
                'id' => $order->id,
                'order_no' => $order->order_no,
                'status' => $order->status?->value ?? (string) $order->status,
                'status_label' => $order->status?->label() ?? (string) $order->status,
                'type' => $order->type?->value ?? (string) $order->type,
                'channel' => $order->channel?->value ?? (string) $order->channel,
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
                'total_price' => (float) $order->total_price,
                'store_price' => (float) ($order->store_price ?? 0),
                'store_net_amount' => (float) ($order->store_net_amount ?? 0),
                'admin_commission_amount' => (float) ($order->admin_commission_amount ?? 0),
                'delivery_fee_driver_amount' => (float) ($order->delivery_fee_driver_amount ?? 0),
                'delivery_fee_platform_amount' => (float) ($order->delivery_fee_platform_amount ?? 0),
                'payment_method' => $order->payment_method?->value ?? (string) $order->payment_method,
                'is_paid' => (bool) $order->is_paid,
                'notes' => $order->notes,
                'otp' => $order->otp,
                'cancellation_reason_code' => $order->cancellation_reason_code,
                'cancelled_at' => $this->detail->fmt($order->cancelled_at, $tz),
                'created_at' => $this->detail->fmt($order->created_at, $tz),
                'settlement_finalized_at' => $this->detail->fmt($order->settlement_finalized_at, $tz),
                'request_id' => $order->request_id,
                'store' => $order->store ? [
                    'id' => $order->store->id,
                    'name' => $order->store->name,
                    'owner_name' => $order->store->owner_name,
                    'address' => $order->store->address,
                    'mobile' => $order->store->user?->mobile,
                    'email' => $order->store->user?->email,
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
                    'name' => $line->product?->name ?? 'Item',
                    'sku' => $line->product?->sku,
                    'quantity' => (int) $line->quantity,
                    'unit_price' => (float) ($line->base_price ?? 0),
                    'line_total' => (float) ($line->price ?? 0),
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
                'trip_start_time' => $trip->is_trip_start ? $this->detail->fmt($trip->trip_start_time, $tz) : null,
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
                    'base_price' => (float) ($bill->base_price ?? 0),
                    'driver_commision' => (float) ($bill->driver_commision ?? 0),
                    'admin_commision' => (float) ($bill->admin_commision ?? 0),
                    'tips' => (float) ($bill->tips ?? $bill->driver_total_tips ?? 0),
                ] : null,
                'track_url' => (! $trip->is_completed && ! $trip->is_cancelled)
                    ? url('/track/request/'.$trip->id)
                    : null,
            ] : null,
            'timeline' => $this->detail->timeline($order, $trip),
            'earnings' => $this->detail->earningsSplit($order, $trip, $driver),
            'applied_settings' => $this->detail->appliedSettings($order, $trip, $driver),
            'actions' => array_merge($this->actionFlags($order), [
                'can_download_customer_invoice' => $canCustomerInvoice,
                'can_download_driver_invoice' => $canDriverInvoice,
                'customer_invoice_url' => $canCustomerInvoice
                    ? route('grocery-delivery.admin.orders.download-invoice', ['id' => $order->id, 'invoice_type' => 'user'])
                    : null,
                'driver_invoice_url' => $canDriverInvoice
                    ? route('grocery-delivery.admin.orders.download-invoice', ['id' => $order->id, 'invoice_type' => 'driver'])
                    : null,
            ]),
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render a customer or driver invoice as self-downloading HTML (client-side PDF via html2pdf.js).
     */
    public function downloadInvoice(string $id, Request $request)
    {
        $invoiceType = (string) $request->query('invoice_type', 'user');
        $order = GroceryOrder::query()->with(['store', 'user', 'items.product'])->findOrFail($id);

        $trip = $order->request_id
            ? RideRequest::query()->with(['driverDetail', 'requestBill'])->find($order->request_id)
            : null;

        if ($invoiceType === 'user') {
            if (! $this->invoices->canDownloadCustomerInvoice($order)) {
                return response()->json(['error' => 'Customer invoice is only available for completed delivery orders.'], 422);
            }
            [$logo, $invoice] = $this->invoices->branding();
            $data = $this->invoices->build($order, $trip);

            return view('grocery-delivery::invoices.customer', compact('data', 'logo', 'invoice'));
        }

        if ($invoiceType === 'driver') {
            if (! $this->invoices->canDownloadDriverInvoice($order, $trip)) {
                return response()->json(['error' => 'Driver invoice requires a completed grocery delivery trip.'], 422);
            }
            [$logo, $invoice] = $this->invoices->branding();
            $data = $this->invoices->build($order, $trip);

            return view('grocery-delivery::invoices.driver', compact('data', 'logo', 'invoice'));
        }

        return response()->json(['error' => 'Invalid invoice type'], 400);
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
            $order = GroceryOrder::query()->find($orderId);
            $isCodOrder = $order && $order->payment_method === GroceryPaymentMethod::Cash;
        }

        $codEligibility = app(DriverCodEligibilityService::class);

        $drivers = Driver::query()
            ->where('active', 1)
            ->where('approve', 1)
            ->whereIn('transport_type', ['delivery', 'both'])
            ->where('accepts_grocery_delivery', true)
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('mobile', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->limit(40)
            ->get()
            ->filter(fn (Driver $driver) => $this->eligibility->isDriverEligibleForManualAssignment($driver))
            ->filter(fn (Driver $driver) => ! $isCodOrder || $codEligibility->canAcceptCod($driver))
            ->map(fn (Driver $driver) => ['id' => $driver->id, 'name' => $driver->name, 'mobile' => $driver->mobile])
            ->values();

        return response()->json(['drivers' => $drivers]);
    }

    public function assignDriver(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate(['driver_id' => ['required']]);

        $order = GroceryOrder::query()->findOrFail($id);
        $this->ensureAssignDriverAllowed($order);
        $order = $this->trips->assignDriver($order, (string) $validated['driver_id']);

        return response()->json(['success' => true, 'order' => $order]);
    }

    public function unassignDriver(string $id): JsonResponse
    {
        $order = GroceryOrder::query()->findOrFail($id);
        $this->ensureUnassignDriverAllowed($order);
        $order = $this->trips->unassignDriver($order);

        return response()->json(['success' => true, 'order' => $order]);
    }

    public function redispatch(string $id): JsonResponse
    {
        $order = GroceryOrder::query()->findOrFail($id);
        $this->ensureRedispatchAllowed($order);
        $order = $this->trips->redispatchAfterDriverRelease($order, 'admin_redispatch', 'Admin redispatch');

        return response()->json(['success' => true, 'order' => $order]);
    }

    public function accept(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $order = GroceryOrder::query()->with('store')->findOrFail($id);

        if (! $order->store) {
            return response()->json(['alertMessage' => 'Order store not found.'], 422);
        }

        $order = $this->orders->accept($order->store, $id);
        $this->applyAuditNote($order, $validated['note'] ?? null, 'accept');

        return response()->json(['successMessage' => 'Order accepted.', 'order' => $this->orderStatusPayload($order->fresh())]);
    }

    public function markPicking(Request $request, string $id): JsonResponse
    {
        return $this->runStageTransition($request, $id, fn ($store) => $this->orders->markPicking($store, $id), 'mark_picking', 'Order marked as picking.');
    }

    public function markPacked(Request $request, string $id): JsonResponse
    {
        return $this->runStageTransition($request, $id, fn ($store) => $this->orders->markPacked($store, $id), 'mark_packed', 'Order marked as packed.');
    }

    public function markReady(Request $request, string $id): JsonResponse
    {
        return $this->runStageTransition($request, $id, fn ($store) => $this->orders->markReady($store, $id), 'mark_ready', 'Order marked ready for pickup.');
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
            'reason_code' => ['nullable', 'string', 'max:100'],
        ]);

        $order = GroceryOrder::query()->findOrFail($id);

        if ($order->status?->isCancelled()) {
            return response()->json(['alertMessage' => 'Order is already cancelled.'], 422);
        }

        if ($order->status?->isTerminal()) {
            return response()->json(['alertMessage' => 'Completed orders cannot be cancelled.'], 422);
        }

        $order = app(GroceryCancellationService::class)->executeCancel(
            $order,
            GroceryOrderRefundService::CANCELLED_BY_ADMIN,
            GroceryOrderStatus::CancelledByAdmin,
            $validated['reason_code'] ?? 'admin_override',
            $validated['reason'] ?? 'Cancelled by admin'
        );

        return response()->json([
            'successMessage' => 'Order cancelled.',
            'order' => ['id' => $order->id, 'status' => $order->status?->value, 'status_label' => $order->status?->label()],
        ]);
    }

    /** Shared runner for the picking/packed/ready admin-override transitions. */
    private function runStageTransition(Request $request, string $id, \Closure $transition, string $action, string $successMessage): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $order = GroceryOrder::query()->with('store')->findOrFail($id);

        if (! $order->store) {
            return response()->json(['alertMessage' => 'Order store not found.'], 422);
        }

        $order = $transition($order->store);
        $this->applyAuditNote($order, $validated['note'] ?? null, $action);

        return response()->json(['successMessage' => $successMessage, 'order' => $this->orderStatusPayload($order->fresh())]);
    }

    private function resolveStatus(GroceryOrder $order): GroceryOrderStatus
    {
        return $order->status instanceof GroceryOrderStatus
            ? $order->status
            : GroceryOrderStatus::from($order->status);
    }

    private function ensureAssignDriverAllowed(GroceryOrder $order): void
    {
        $status = $this->resolveStatus($order);

        if ($status->isTerminal()) {
            abort(422, 'Driver actions are not available for completed or cancelled orders.');
        }

        if (! in_array($status, [GroceryOrderStatus::ReadyForPickup, GroceryOrderStatus::DriverAssigned], true)) {
            abort(422, 'Driver can only be assigned when the order is ready for pickup.');
        }
    }

    private function ensureUnassignDriverAllowed(GroceryOrder $order): void
    {
        $this->ensureAssignDriverAllowed($order);

        if (! $order->request_id) {
            abort(422, 'This order has no active trip to unassign.');
        }
    }

    private function ensureRedispatchAllowed(GroceryOrder $order): void
    {
        $status = $this->resolveStatus($order);

        if ($status->isTerminal()) {
            abort(422, 'Redispatch is not available for completed or cancelled orders.');
        }

        if (! in_array($status, [GroceryOrderStatus::ReadyForPickup, GroceryOrderStatus::DriverAssigned], true)) {
            abort(422, 'Redispatch is only available when the order is ready for pickup or a driver is assigned (before pickup).');
        }
    }

    /**
     * @return array<string, bool>
     */
    private function actionFlags(GroceryOrder $order): array
    {
        $status = $this->resolveStatus($order);
        $isTerminal = $status->isTerminal();

        return [
            'can_accept' => $status === GroceryOrderStatus::Placed,
            'can_mark_picking' => $status === GroceryOrderStatus::StoreAccepted,
            'can_mark_packed' => in_array($status, [GroceryOrderStatus::StoreAccepted, GroceryOrderStatus::Picking], true),
            'can_mark_ready' => in_array($status, [GroceryOrderStatus::StoreAccepted, GroceryOrderStatus::Picking, GroceryOrderStatus::Packed], true),
            'can_assign_driver' => ! $isTerminal && in_array($status, [GroceryOrderStatus::ReadyForPickup, GroceryOrderStatus::DriverAssigned], true),
            'can_unassign_driver' => ! $isTerminal && $status === GroceryOrderStatus::DriverAssigned && (bool) $order->request_id,
            'can_redispatch' => ! $isTerminal && in_array($status, [GroceryOrderStatus::ReadyForPickup, GroceryOrderStatus::DriverAssigned], true),
            'can_cancel' => ! $isTerminal && ! $status->isCancelled(),
        ];
    }

    private function applyAuditNote(GroceryOrder $order, ?string $note, string $action): void
    {
        if (blank($note)) {
            return;
        }

        $line = sprintf('[Admin %s %s] %s', $action, now()->toDateTimeString(), trim($note));
        $existing = trim((string) $order->notes);
        $order->update(['notes' => $existing === '' ? $line : $existing."\n".$line]);
    }

    /**
     * @return array{id: string, status: string|null, status_label: string|null}
     */
    private function orderStatusPayload(GroceryOrder $order): array
    {
        return ['id' => $order->id, 'status' => $order->status?->value, 'status_label' => $order->status?->label()];
    }

    private function tripStatusLabel(RideRequest $trip): string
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
