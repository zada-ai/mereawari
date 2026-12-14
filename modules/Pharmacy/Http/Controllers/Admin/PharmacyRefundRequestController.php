<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Models\PharmacyRefundRequest;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Services\PharmacyOrderRefundService;

/**
 * @group Pharmacy-Admin-RefundRequests
 *
 * Review, filter, approve, and decline pharmacy order refund requests. Wallet-paid
 * cancellations are refunded immediately (wallet credit) and recorded here already
 * 'completed'. Online-gateway-paid cancellations are queued as 'requested' — an
 * admin must process the PSP refund manually and then approve it here, the same
 * manual-PSP workflow Food uses.
 */
class PharmacyRefundRequestController extends Controller
{
    public function __construct(private readonly PharmacyOrderRefundService $refunds)
    {
    }

    public function index(): Response
    {
        $zoneIds = PharmacyStore::query()
            ->whereNotNull('zone_id')
            ->distinct()
            ->pluck('zone_id');

        $zones = Zone::query()
            ->whereIn('id', $zoneIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        $stores = PharmacyStore::query()
            ->orderBy('name')
            ->get(['id', 'name', 'branch_code', 'zone_id']);

        return Inertia::render('pharmacy-delivery/admin/refund-requests/index', [
            'zones' => $zones,
            'stores' => $stores,
            'statuses' => [
                ['value' => '', 'label' => 'All statuses'],
                ['value' => 'requested', 'label' => 'Requested'],
                ['value' => 'completed', 'label' => 'Completed'],
                ['value' => 'declined', 'label' => 'Declined'],
            ],
            'cancelledByOptions' => [
                ['value' => '', 'label' => 'All sources'],
                ['value' => PharmacyOrderRefundService::CANCELLED_BY_STORE, 'label' => 'Store'],
                ['value' => PharmacyOrderRefundService::CANCELLED_BY_USER, 'label' => 'Customer'],
                ['value' => PharmacyOrderRefundService::CANCELLED_BY_DRIVER, 'label' => 'Driver'],
                ['value' => PharmacyOrderRefundService::CANCELLED_BY_ADMIN, 'label' => 'Admin'],
                ['value' => PharmacyOrderRefundService::CANCELLED_BY_AUTO, 'label' => 'Auto'],
            ],
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:requested,completed,declined'],
            'zone_id' => ['nullable', 'integer'],
            'pharmacy_store_id' => ['nullable', 'integer'],
            'cancelled_by' => ['nullable', 'string'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = min(max((int) ($validated['per_page'] ?? 20), 1), 50);

        $paginator = PharmacyRefundRequest::query()
            ->with([
                'user:id,name,mobile,email',
                'order:id,order_no,total_price,pharmacy_store_id,created_at',
                'order.store:id,name,zone_id,branch_code',
                'order.store.zone:id,name',
            ])
            ->when(! empty($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(! empty($validated['cancelled_by']), fn ($q) => $q->where('cancelled_by', $validated['cancelled_by']))
            ->when(! empty($validated['pharmacy_store_id']), function ($q) use ($validated) {
                $q->whereHas('order', fn ($order) => $order->where('pharmacy_store_id', $validated['pharmacy_store_id']));
            })
            ->when(! empty($validated['zone_id']), function ($q) use ($validated) {
                $q->whereHas('order.store', fn ($store) => $store->where('zone_id', $validated['zone_id']));
            })
            ->when(! empty($validated['date_from']), fn ($q) => $q->whereDate('created_at', '>=', $validated['date_from']))
            ->when(! empty($validated['date_to']), fn ($q) => $q->whereDate('created_at', '<=', $validated['date_to']))
            ->when(! empty($validated['search']), function ($q) use ($validated) {
                $search = $validated['search'];
                $q->where(function ($inner) use ($search) {
                    $inner->whereHas('order', fn ($order) => $order->where('order_no', 'like', '%'.$search.'%'))
                        ->orWhereHas('user', function ($user) use ($search) {
                            $user->where('name', 'like', '%'.$search.'%')
                                ->orWhere('mobile', 'like', '%'.$search.'%')
                                ->orWhere('email', 'like', '%'.$search.'%');
                        })
                        ->orWhereHas('order.store', fn ($store) => $store->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->latest()
            ->paginate($perPage);

        $paginator->getCollection()->transform(fn (PharmacyRefundRequest $refund) => [
            'id' => $refund->id,
            'status' => $refund->status,
            'original_amount' => (float) $refund->original_amount,
            'cancellation_fee' => (float) $refund->cancellation_fee,
            'refund_amount' => (float) $refund->refund_amount,
            'cancelled_by' => $refund->cancelled_by,
            'gateway' => $refund->gateway,
            'psp_reference' => $refund->psp_reference,
            'admin_notes' => $refund->admin_notes,
            'created_at' => $refund->created_at?->toDateTimeString(),
            'processed_at' => $refund->processed_at?->toDateTimeString(),
            'user' => $refund->user ? [
                'name' => $refund->user->name,
                'mobile' => $refund->user->mobile,
                'email' => $refund->user->email,
            ] : null,
            'order' => $refund->order ? [
                'order_no' => $refund->order->order_no,
                'total_price' => (float) $refund->order->total_price,
                'created_at' => $refund->order->created_at?->toDateTimeString(),
            ] : null,
            'store' => $refund->order?->store ? [
                'id' => $refund->order->store->id,
                'name' => $refund->order->store->name,
                'branch_code' => $refund->order->store->branch_code,
            ] : null,
            'zone' => $refund->order?->store?->zone ? [
                'id' => $refund->order->store->zone->id,
                'name' => $refund->order->store->zone->name,
            ] : null,
        ]);

        return response()->json($paginator);
    }

    /**
     * Approve a refund request after manual PSP processing (does not call the gateway).
     */
    public function approve(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'psp_reference' => ['nullable', 'string', 'max:191'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $refund = PharmacyRefundRequest::query()->with('order')->findOrFail($id);
        $refund = $this->refunds->approveRefund(
            $refund,
            (int) auth()->id(),
            $validated['admin_notes'] ?? null,
            $validated['psp_reference'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Marked as refunded after manual PSP. This did not trigger an automatic gateway refund.',
            'refund' => $refund,
        ]);
    }

    /**
     * Decline a pending refund request with optional admin notes.
     */
    public function decline(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $refund = PharmacyRefundRequest::query()->findOrFail($id);
        $refund = $this->refunds->declineRefund($refund, (int) auth()->id(), $validated['admin_notes'] ?? null);

        return response()->json(['success' => true, 'refund' => $refund]);
    }
}
