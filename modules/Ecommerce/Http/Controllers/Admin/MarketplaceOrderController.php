<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceSellerLedgerEntry;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceAdminAudit;
use Modules\Ecommerce\Services\EcommerceCourierService;
use Modules\Ecommerce\Services\EcommerceOrderInvoicePresenter;
use Modules\Ecommerce\Services\EcommerceOrderService;

/**
 * @group Ecommerce-Admin-Orders
 *
 * A read-mostly view of every seller share, for support: where it is, which courier job carries it, and the few
 * things an admin may do (offer the job again when no courier took it, cancel the share with a full refund).
 * Delivery itself is run from the Courier screens; this page only mirrors it.
 */
class MarketplaceOrderController extends Controller
{
    public function __construct(
        private readonly EcommerceOrderService $orders,
        private readonly EcommerceCourierService $courier,
        private readonly EcommerceOrderInvoicePresenter $invoices,
    ) {
    }

    public function index(): Response
    {
        $statuses = collect(Status::cases())->map(fn (Status $s) => ['value' => $s->value, 'label' => ucfirst(str_replace('_', ' ', $s->value))])->all();

        return Inertia::render('ecommerce/admin/orders/index', [
            'app_for' => env('APP_FOR'),
            'can' => [
                'support' => access()->hasPermissions(['ecommerce-support']),
                'finance' => access()->hasPermissions(['ecommerce-finance']),
            ],
            'statuses' => array_merge([['value' => '', 'label' => 'All statuses'], ['value' => 'needs_attention', 'label' => 'Needs attention']], $statuses),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:40'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = EcommerceSubOrder::query()
            ->with(['order:id,order_no,payment_method,user_id', 'order.user:id,name,mobile', 'store:id,name'])
            ->when(($validated['status'] ?? '') === 'needs_attention', fn ($q) => $q->whereIn('status', [
                Status::CourierUnavailable->value, Status::DeliveryFailed->value, Status::ReturningToSeller->value,
            ]))
            ->when(! empty($validated['status']) && $validated['status'] !== 'needs_attention' && Status::tryFrom($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(! empty($validated['date_from']), fn ($q) => $q->whereDate('created_at', '>=', $validated['date_from']))
            ->when(! empty($validated['date_to']), fn ($q) => $q->whereDate('created_at', '<=', $validated['date_to']))
            ->when(! empty($validated['search']), function ($q) use ($validated) {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $validated['search']).'%';
                $q->where(function ($inner) use ($like) {
                    $inner->whereRaw("sub_order_no LIKE ? ESCAPE '!'", [$like])
                        ->orWhereHas('order.user', fn ($u) => $u->whereRaw("name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("mobile LIKE ? ESCAPE '!'", [$like]))
                        ->orWhereHas('store', fn ($s) => $s->whereRaw("name LIKE ? ESCAPE '!'", [$like]));
                });
            })
            ->latest('id')
            ->paginate(min(max((int) ($validated['per_page'] ?? 20), 1), 50));

        $paginator->getCollection()->transform(fn (EcommerceSubOrder $s) => [
            'id' => $s->id,
            'sub_order_no' => $s->sub_order_no,
            'status' => $s->status->value,
            'total' => (float) $s->total,
            'refunded_amount' => (float) $s->refunded_amount,
            'payment_method' => $s->order?->payment_method,
            'seller' => $s->store?->name,
            'customer' => $s->order?->user ? ['name' => $s->order->user->name, 'mobile' => $s->order->user->mobile] : null,
            'courier_order_id' => $s->courier_order_id,
            'courier_return_order_id' => $s->courier_return_order_id,
            'driver_name' => $s->driver_name,
            'delivery_fault' => $s->delivery_fault,
            'delivery_failure_code' => $s->delivery_failure_code,
            'courier_unavailable_at' => $s->courier_unavailable_at?->toDateTimeString(),
            'created_at' => $s->created_at?->toDateTimeString(),
            'can_retry' => $s->status === Status::CourierUnavailable,
            'can_cancel' => in_array($s->status, [Status::Placed, Status::SellerConfirmed, Status::Packed, Status::AwaitingCourier, Status::CourierAssigned, Status::CourierUnavailable], true),
        ]);

        return response()->json($paginator);
    }

    public function retry(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        $sub = $this->courier->retry($id);
        abort_if(! $sub, 404);
        EcommerceAdminAudit::record('retry_courier', 'sub_order', $id, null, ['status' => $sub->fresh()->status->value], $sub->ecommerce_store_id);

        return response()->json(['success' => true, 'status' => $sub->fresh()->status->value]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        try {
            $sub = $this->orders->adminCancel($id, $validated['reason']);
        } catch (EcommerceOrderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus);
        }

        EcommerceAdminAudit::record('cancel', 'sub_order', $id, $validated['reason'], ['refunded' => $sub->refunded_amount], $sub->ecommerce_store_id);

        return response()->json(['success' => true, 'status' => $sub->status->value, 'refunded_amount' => $sub->refunded_amount]);
    }

    /** One page for everything about a share: money, courier, returns, history and who did what. */
    public function show(int $id): Response
    {
        abort_unless(EcommerceSubOrder::query()->whereKey($id)->exists(), 404);

        return Inertia::render('ecommerce/admin/orders/show', [
            'app_for' => env('APP_FOR'),
            'sub_order_id' => $id,
            'can' => ['support' => access()->hasPermissions(['ecommerce-support']), 'finance' => access()->hasPermissions(['ecommerce-finance'])],
        ]);
    }

    /** Customer invoice (every delivered share of the order) or the seller's copy of this one share. */
    public function invoice(Request $request, int $id)
    {
        $type = $request->query('type', EcommerceOrderInvoicePresenter::CUSTOMER);
        abort_unless(in_array($type, [EcommerceOrderInvoicePresenter::CUSTOMER, EcommerceOrderInvoicePresenter::SELLER], true), 400);

        $share = EcommerceSubOrder::query()->with('order')->findOrFail($id);
        $data = $this->invoices->build($share->order, $type, $share->id);
        if ($data === null) {
            return response()->json(['error' => 'An invoice is available once the order is delivered.'], 422);
        }
        [$logo, $invoice] = $this->invoices->branding();

        return view('ecommerce::invoices.order', compact('data', 'logo', 'invoice'));
    }

    public function detail(int $id): JsonResponse
    {
        $s = EcommerceSubOrder::query()->with(['order.user:id,name,mobile', 'store:id,name', 'items', 'returns.items.orderItem', 'refundRequests'])->findOrFail($id);
        $o = $s->order;
        $job = $s->courier_order_id && class_exists(\Modules\Courier\Models\CourierOrder::class)
            ? \Modules\Courier\Models\CourierOrder::query()->find($s->courier_order_id, ['id', 'order_no', 'status', 'claimed_by_driver_id', 'total_price', 'driver_amount'])
            : null;

        return response()->json(['data' => [
            'id' => $s->id,
            'sub_order_no' => $s->sub_order_no,
            'order_no' => $o?->order_no,
            'status' => $s->status->value,
            'status_label' => $s->status->label(),
            'placed_at' => $o?->placed_at?->toDateTimeString(),
            'seller' => ['id' => $s->ecommerce_store_id, 'name' => $s->store?->name],
            'customer' => ['name' => $o?->contact_name, 'mobile' => $o?->contact_phone, 'address' => $o?->delivery_address, 'account' => $o?->user?->name],
            'payment' => ['method' => $o?->payment_method, 'is_paid' => (bool) $o?->is_paid],
            'money' => [
                'items' => $s->items_total, 'shipping' => $s->shipping_fee, 'handling' => $s->handling_fee, 'platform_fee' => $s->platform_fee, 'discount' => $s->discount_total, 'promo_code' => $o?->promo_code, 'cancellation_fee' => $s->cancellation_fee, 'tax' => $s->tax_total, 'total' => $s->total,
                'commission' => $s->commission_amount, 'seller_net' => $s->seller_net, 'refunded' => $s->refunded_amount,
                'courier_price' => $s->courier_total_price, 'driver_amount' => $s->courier_driver_amount,
            ],
            'items' => $s->items->map(fn ($i) => ['name' => $i->product_name, 'label' => $i->variant_label, 'quantity' => $i->quantity, 'unit_price' => $i->unit_price, 'line_total' => $i->line_total])->all(),
            'courier' => [
                'job' => $job ? ['order_no' => $job->order_no, 'status' => $job->status] : null,
                'driver_name' => $s->driver_name,
                'pickup_code' => $s->pickup_code,
                'delivery_code' => $s->delivery_code,
                'handed_off_at' => $s->handed_off_at?->toDateTimeString(),
                'picked_up_at' => $s->picked_up_at?->toDateTimeString(),
                'delivered_at' => $s->delivered_at?->toDateTimeString(),
                'failure_code' => $s->delivery_failure_code,
                'fault' => $s->delivery_fault,
            ],
            'returns' => $s->returns->map(fn ($r) => ['id' => $r->id, 'return_no' => $r->return_no, 'status' => $r->status->label(), 'reason' => $r->reason_code, 'refund' => $r->refund_amount, 'items' => $r->items->map(fn ($l) => ($l->orderItem?->product_name ?? 'Item').' × '.$l->quantity)->all()])->all(),
            'refund_requests' => $s->refundRequests->map(fn ($r) => ['status' => $r->status, 'amount' => $r->refund_amount, 'reference' => $r->psp_reference])->all(),
            'ledger' => EcommerceSellerLedgerEntry::query()->where('ecommerce_sub_order_id', $s->id)->orderBy('id')->get()->map(fn ($e) => ['type' => $e->type, 'amount' => $e->amount, 'note' => $e->note, 'paid' => $e->payout_id !== null, 'at' => $e->created_at?->toDateTimeString()])->all(),
            'timeline' => \Modules\Ecommerce\Models\EcommerceOrderEvent::query()->where('ecommerce_sub_order_id', $s->id)->orderBy('id')->get()->map(fn ($e) => ['type' => $e->type, 'actor' => $e->actor, 'note' => $e->note, 'at' => $e->created_at?->toDateTimeString()])->all(),
            'admin_actions' => array_map(fn ($a) => $a + ['at' => $a['at']], EcommerceAdminAudit::for('sub_order', $s->id)),
            'can_retry' => $s->status === Status::CourierUnavailable,
            'can_cancel' => in_array($s->status, [Status::Placed, Status::SellerConfirmed, Status::Packed, Status::AwaitingCourier, Status::CourierAssigned, Status::CourierUnavailable], true),
            'can_mark_lost' => in_array($s->status, [Status::AwaitingCourier, Status::CourierAssigned, Status::OutForDelivery, Status::CourierUnavailable], true),
        ]]);
    }

    public function markLost(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        try {
            $sub = $this->courier->markLost($id, $validated['reason']);
        } catch (EcommerceOrderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus);
        }
        EcommerceAdminAudit::record('mark_lost', 'sub_order', $id, $validated['reason'], ['refunded' => $sub->refunded_amount], $sub->ecommerce_store_id);

        return response()->json(['success' => true, 'status' => $sub->status->value, 'refunded_amount' => $sub->refunded_amount]);
    }
}
