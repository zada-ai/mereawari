<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceSellerLedgerEntry;
use Modules\Ecommerce\Models\EcommerceSellerPayout;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceAdminAudit;
use Modules\Ecommerce\Services\EcommercePayoutService;
use Modules\Ecommerce\Services\EcommerceSellerLedgerService;

/**
 * @group Ecommerce-Admin-Payouts
 *
 * Seller payouts: what each seller is owed, payout batches (build, mark paid after paying outside the system, cancel),
 * withholding a seller or a share, and manual adjustments. The platform moves no money here.
 */
class SellerPayoutController extends Controller
{
    public function __construct(
        private readonly EcommercePayoutService $payouts,
        private readonly EcommerceSellerLedgerService $ledger,
    ) {
    }

    public function index(): Response
    {
        return Inertia::render('ecommerce/admin/payouts/index', [
            'app_for' => env('APP_FOR'),
            'can' => [
                'support' => access()->hasPermissions(['ecommerce-support']),
                'finance' => access()->hasPermissions(['ecommerce-finance']),
            ],
            'minimum' => EcommercePayoutService::minimumAmount(),
            'hold_days' => EcommerceSellerLedgerService::holdDays(),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $v = $request->validate(['status' => ['nullable', 'in:pending,paid,cancelled'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        $paginator = EcommerceSellerPayout::query()->with('store:id,name')
            ->when(! empty($v['status']), fn ($q) => $q->where('status', $v['status']))
            ->latest('id')->paginate(min(max((int) ($v['per_page'] ?? 20), 1), 50));

        $paginator->getCollection()->transform(fn (EcommerceSellerPayout $p) => [
            'id' => $p->id,
            'payout_no' => $p->payout_no,
            'seller' => $p->store?->name,
            'amount' => $p->amount,
            'entry_count' => $p->entry_count,
            'status' => $p->status,
            'reference_no' => $p->reference_no,
            'account' => collect($p->payout_snapshot['fields'] ?? [])->map(fn ($f) => ucfirst((string) $f['name']).': '.$f['value'])->prepend($p->payout_snapshot['method_name'] ?? '')->filter()->implode(' · '),
            'created_at' => $p->created_at?->toDateTimeString(),
            'paid_at' => $p->paid_at?->toDateTimeString(),
        ]);

        return response()->json($paginator);
    }

    /** What each seller with anything on the ledger is owed. */
    public function balances(): JsonResponse
    {
        $ids = EcommerceSellerLedgerEntry::query()->distinct()->pluck('ecommerce_store_id');
        $rows = EcommerceStore::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'payout_withheld_at', 'payout_withheld_reason'])
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'withheld' => $s->payout_withheld_at !== null, 'withheld_reason' => $s->payout_withheld_reason] + $this->ledger->summary($s->id));

        return response()->json(['data' => $rows->values()->all()]);
    }

    public function build(): JsonResponse
    {
        return $this->guard(function () {
            $built = $this->payouts->buildAll();
            EcommerceAdminAudit::record('build_payouts', 'payout', 'batch', null, ['built' => $built]);

            return ['built' => $built];
        });
    }

    public function markPaid(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['reference' => ['required', 'string', 'max:191'], 'notes' => ['nullable', 'string', 'max:1000']]);

        return $this->guard(function () use ($id, $v) {
            $p = $this->payouts->markPaid($id, $v['reference'], (int) auth()->id(), $v['notes'] ?? null);
            EcommerceAdminAudit::record('mark_paid', 'payout', $id, $v['notes'] ?? null, ['reference' => $v['reference'], 'amount' => $p->amount], $p->ecommerce_store_id);

            return ['status' => $p->status];
        });
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);

        return $this->guard(function () use ($id, $v) {
            $p = $this->payouts->cancel($id, (int) auth()->id(), $v['notes'] ?? null);
            EcommerceAdminAudit::record('cancel_payout', 'payout', $id, $v['notes'] ?? null, ['amount' => $p->amount], $p->ecommerce_store_id);

            return ['status' => $p->status];
        });
    }

    public function withhold(Request $request, int $storeId): JsonResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255'], 'sub_order_id' => ['nullable', 'integer']]);

        return $this->guard(function () use ($storeId, $v) {
            $this->payouts->withhold($storeId, $v['sub_order_id'] ?? null, $v['reason']);
            EcommerceAdminAudit::record('withhold', $v['sub_order_id'] ?? null ? 'sub_order' : 'seller', $v['sub_order_id'] ?? $storeId, $v['reason'], [], $storeId);

            return ['withheld' => true];
        });
    }

    public function resume(Request $request, int $storeId): JsonResponse
    {
        $v = $request->validate(['sub_order_id' => ['nullable', 'integer']]);

        return $this->guard(function () use ($storeId, $v) {
            $this->payouts->resume($storeId, $v['sub_order_id'] ?? null);
            EcommerceAdminAudit::record('resume', $v['sub_order_id'] ?? null ? 'sub_order' : 'seller', $v['sub_order_id'] ?? $storeId, null, [], $storeId);

            return ['withheld' => false];
        });
    }

    public function adjust(Request $request, int $storeId): JsonResponse
    {
        $v = $request->validate(['amount' => ['required', 'numeric', 'not_in:0', 'between:-1000000,1000000'], 'note' => ['required', 'string', 'min:3', 'max:255'], 'key' => ['required', 'string', 'max:40']]);
        abort_unless(EcommerceStore::query()->whereKey($storeId)->exists(), 404);

        return $this->guard(function () use ($storeId, $v) {
            $entry = $this->ledger->adjust($storeId, (float) $v['amount'], $v['note'], (int) auth()->id(), $v['key']);
            if ($entry) {
                EcommerceAdminAudit::record('adjust', 'ledger', $entry->id, $v['note'], ['amount' => (float) $v['amount']], $storeId);
            }

            return ['posted' => $entry !== null];
        });
    }

    private function guard(callable $action): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }
        try {
            return response()->json(['success' => true] + $action());
        } catch (EcommerceOrderException $e) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus);
        }
    }
}
