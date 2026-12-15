<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\EcommerceRefundRequest;
use Modules\Ecommerce\Services\EcommerceAdminAudit;
use Modules\Ecommerce\Services\EcommerceRefundService;

/**
 * @group Ecommerce-Admin-RefundRequests
 *
 * Gateway refunds waiting for a person. Customers who paid by wallet are refunded at once and never appear
 * here. A customer who paid through the payment gateway gets a `requested` row when a seller's share is
 * rejected / cancelled / expired (or a payment arrived for an order that no longer exists): an admin refunds
 * it in the payment provider's dashboard and then records it here with the provider's reference. Marking a
 * refund done does NOT call the gateway.
 */
class RefundRequestController extends Controller
{
    public function __construct(private readonly EcommerceRefundService $refunds)
    {
    }

    public function index(): Response
    {
        return Inertia::render('ecommerce/admin/refund-requests/index', [
            'app_for' => env('APP_FOR'),
            'can' => ['finance' => access()->hasPermissions(['ecommerce-finance'])],
            'statuses' => [
                ['value' => '', 'label' => 'All statuses'],
                ['value' => EcommerceRefundRequest::REQUESTED, 'label' => 'Requested'],
                ['value' => EcommerceRefundRequest::COMPLETED, 'label' => 'Completed'],
                ['value' => EcommerceRefundRequest::DECLINED, 'label' => 'Declined'],
            ],
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:requested,completed,declined'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = EcommerceRefundRequest::query()
            ->with(['user:id,name,mobile,email', 'order:id,order_no,grand_total,payment_method', 'subOrder:id,sub_order_no,ecommerce_store_id,total', 'subOrder.store:id,name'])
            ->when(! empty($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(! empty($validated['date_from']), fn ($q) => $q->whereDate('created_at', '>=', $validated['date_from']))
            ->when(! empty($validated['date_to']), fn ($q) => $q->whereDate('created_at', '<=', $validated['date_to']))
            ->when(! empty($validated['search']), function ($q) use ($validated) {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $validated['search']).'%';
                $q->where(function ($inner) use ($like) {
                    $inner->whereHas('order', fn ($o) => $o->whereRaw("order_no LIKE ? ESCAPE '!'", [$like]))
                        ->orWhereHas('user', fn ($u) => $u->whereRaw("name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("mobile LIKE ? ESCAPE '!'", [$like])->orWhereRaw("email LIKE ? ESCAPE '!'", [$like]))
                        ->orWhere('psp_reference', 'like', $like);
                });
            })
            ->latest('id')
            ->paginate(min(max((int) ($validated['per_page'] ?? 20), 1), 50));

        $paginator->getCollection()->transform(fn (EcommerceRefundRequest $r) => [
            'id' => $r->id,
            'status' => $r->status,
            'refund_amount' => (float) $r->refund_amount,
            'original_amount' => (float) $r->original_amount,
            'gateway' => $r->gateway,
            'cancelled_by' => $r->cancelled_by,
            'reason' => $r->reason,
            'psp_reference' => $r->psp_reference,
            'admin_notes' => $r->admin_notes,
            'created_at' => $r->created_at?->toDateTimeString(),
            'processed_at' => $r->processed_at?->toDateTimeString(),
            'user' => $r->user ? ['name' => $r->user->name, 'mobile' => $r->user->mobile, 'email' => $r->user->email] : null,
            'order_no' => $r->order?->order_no,
            'sub_order_no' => $r->subOrder?->sub_order_no,
            'seller' => $r->subOrder?->store?->name,
        ]);

        return response()->json($paginator);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'psp_reference' => ['required', 'string', 'max:191'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $refund = $this->refunds->complete(
            EcommerceRefundRequest::query()->findOrFail($id),
            (int) auth()->id(),
            $validated['psp_reference'],
            $validated['admin_notes'] ?? null
        );

        EcommerceAdminAudit::record('refund_completed', 'sub_order', $refund->ecommerce_sub_order_id ?? $refund->ecommerce_order_id, $validated['admin_notes'] ?? null, ['psp_reference' => $validated['psp_reference'], 'amount' => $refund->refund_amount]);

        return response()->json([
            'success' => true,
            'message' => 'Marked as refunded after manual refund through the payment provider. No gateway call was made.',
            'refund' => $refund,
        ]);
    }

    public function decline(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate(['admin_notes' => ['nullable', 'string', 'max:1000']]);

        $declined = $this->refunds->decline(EcommerceRefundRequest::query()->findOrFail($id), (int) auth()->id(), $validated['admin_notes'] ?? null);
        EcommerceAdminAudit::record('refund_declined', 'sub_order', $declined->ecommerce_sub_order_id ?? $declined->ecommerce_order_id, $validated['admin_notes'] ?? null, ['amount' => $declined->refund_amount]);

        return response()->json(['success' => true, 'refund' => $declined]);
    }
}
