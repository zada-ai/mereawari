<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Enums\EcommerceReturnStatus as Status;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Services\EcommerceAdminAudit;
use Modules\Ecommerce\Services\EcommerceCustomerRiskService;
use Modules\Ecommerce\Services\EcommerceReturnCourierService;
use Modules\Ecommerce\Services\EcommerceReturnService;

/**
 * @group Ecommerce-Admin-Returns
 *
 * Returns queue for support: what needs a decision (disputes, rejections the customer appealed), what is stuck
 * (no courier for the pickup), and the history. Decisions go through the same service as the seller's actions.
 */
class MarketplaceReturnController extends Controller
{
    public function __construct(
        private readonly EcommerceReturnService $returns,
        private readonly EcommerceReturnCourierService $courier,
        private readonly EcommerceCustomerRiskService $risk,
    ) {
    }

    public function index(): Response
    {
        $statuses = collect(Status::cases())->map(fn (Status $s) => ['value' => $s->value, 'label' => $s->label()])->all();

        return Inertia::render('ecommerce/admin/returns/index', [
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
        $v = $request->validate([
            'status' => ['nullable', 'string', 'max:40'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = EcommerceReturnRequest::query()
            ->with(['subOrder:id,sub_order_no,ecommerce_store_id', 'subOrder.store:id,name', 'order:id,order_no,contact_name,contact_phone', 'items.orderItem'])
            ->when(($v['status'] ?? '') === 'needs_attention', fn ($q) => $q->where(function ($w) {
                $w->where('status', Status::Disputed->value)
                    ->orWhere(fn ($x) => $x->where('status', Status::Approved->value)->whereNotNull('pickup_unavailable_at'))
                    ->orWhere(fn ($x) => $x->where('status', Status::Rejected->value)->where('rejected_at', '>=', now()->subDays(EcommerceReturnService::appealDays())));
            }))
            ->when(! empty($v['status']) && $v['status'] !== 'needs_attention' && Status::tryFrom($v['status']), fn ($q) => $q->where('status', $v['status']))
            ->when(! empty($v['search']), function ($q) use ($v) {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $v['search']).'%';
                $q->where(fn ($i) => $i->whereRaw("return_no LIKE ? ESCAPE '!'", [$like])->orWhereHas('order', fn ($o) => $o->whereRaw("order_no LIKE ? ESCAPE '!'", [$like])->orWhereRaw("contact_name LIKE ? ESCAPE '!'", [$like])));
            })
            ->latest('id')->paginate(min(max((int) ($v['per_page'] ?? 20), 1), 50));

        $risks = [];   // one calculation per customer, however many of their returns are on the page
        $paginator->getCollection()->transform(function (EcommerceReturnRequest $r) use (&$risks) {
            $risks[$r->user_id] ??= $this->risk->returnRisk($r->user_id);

            return $this->row($r, $risks[$r->user_id]);
        });

        return response()->json($paginator);
    }

    /** @return array<string, mixed> */
    private function row(EcommerceReturnRequest $r, array $risk): array
    {
        return [
            'customer_risk' => $risk,
            'id' => $r->id,
            'return_no' => $r->return_no,
            'sub_order_no' => $r->subOrder?->sub_order_no,
            'seller' => $r->subOrder?->store?->name,
            'customer' => $r->order?->contact_name,
            'status' => $r->status->value,
            'status_label' => $r->status->label(),
            'reason_code' => $r->reason_code,
            'reason_note' => $r->reason_note,
            'fault' => $r->fault,
            'dispute_by' => $r->dispute_by,
            'dispute_note' => $r->dispute_note,
            'reject_reason' => $r->reject_reason,
            'refund_amount' => $r->refund_amount,
            'seller_debit' => round((float) $r->seller_debit + (float) $r->seller_shipping_debit, 2),
            'items' => $r->items->map(fn ($l) => ($l->orderItem?->product_name ?? 'Item').' × '.$l->quantity)->all(),
            'photos' => array_map(fn ($p) => str_starts_with((string) $p, 'http') ? $p : asset('storage/uploads/ecommerce/returns/'.$p), $r->photos ?? []),
            'received' => $r->received_at !== null,
            'pickup_unavailable_at' => $r->pickup_unavailable_at?->toDateTimeString(),
            'created_at' => $r->created_at?->toDateTimeString(),
            'can_decide' => in_array($r->status, [Status::Requested, Status::Rejected, Status::Disputed], true),
            'can_retry_pickup' => $r->status === Status::Approved && $r->pickup_unavailable_at !== null,
        ];
    }

    /**
     * @bodyParam decision string required approve|reject|refund_without_return
     * @bodyParam fault string customer|seller|platform: who pays for the return
     * @bodyParam resellable boolean Whether returned goods go back on sale
     */
    public function decide(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        $v = $request->validate([
            'decision' => ['required', 'in:approve,reject,refund_without_return'],
            'fault' => ['nullable', 'in:customer,seller,platform'],
            'note' => ['required', 'string', 'min:3', 'max:1000'],
            'resellable' => ['nullable', 'boolean'],
        ]);

        try {
            $r = $this->returns->adminDecide($id, (int) auth()->id(), $v['decision'], $v['fault'] ?? null, $v['note'], isset($v['resellable']) ? (bool) $v['resellable'] : null);
        } catch (EcommerceOrderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus);
        }

        EcommerceAdminAudit::record('decide_'.$v['decision'], 'return', $id, $v['note'], ['fault' => $v['fault'] ?? null, 'result' => $r->status->value, 'refund' => $r->refund_amount], $r->ecommerce_store_id);

        return response()->json(['success' => true, 'status' => $r->status->value]);
    }

    public function retryPickup(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        $r = $this->courier->retry($id);
        abort_if(! $r, 404);
        EcommerceAdminAudit::record('retry_pickup', 'return', $id, null, [], $r->ecommerce_store_id);

        return response()->json(['success' => true, 'status' => $r->fresh()->status->value]);
    }
}
