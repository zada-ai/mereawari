<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStorePayout;
use Modules\Pharmacy\Services\PharmacyStorePayoutMethodService;
use Modules\Pharmacy\Services\StorePayoutService;

/**
 * @group Pharmacy-Admin-Store-Payouts
 *
 * Admin UI and JSON endpoints for creating and settling pharmacy store payout batches.
 */
class PharmacyStorePayoutController extends Controller
{
    public function __construct(
        private readonly StorePayoutService $payouts,
        private readonly PharmacyStorePayoutMethodService $payoutMethods,
    ) {
    }

    public function index(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/payouts/index', ['app_for' => env('APP_FOR')]);
    }

    /**
     * Paginated list of payout batches, optionally filtered by status.
     */
    public function list(Request $request): JsonResponse
    {
        $status = $request->string('status')->toString();

        $paginator = PharmacyStorePayout::query()
            ->with(['store:id,name,branch_code'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20);

        return response()->json([
            'results' => $paginator->items(),
            'paginator' => $paginator,
        ]);
    }

    /**
     * Return a payout batch with the branch's payout method details and linked orders.
     */
    public function show(int $id): JsonResponse
    {
        $payout = PharmacyStorePayout::query()
            ->with([
                'store:id,name,branch_code,food_store_payout_method_id',
                'store.payoutMethod:id,method_name',
                'store.payoutInfos.field:id,input_field_name,food_store_payout_method_id',
                'payoutOrders.order:id,order_no,store_net_amount,created_at',
            ])
            ->findOrFail($id);

        $payoutDetails = $payout->payout_snapshot;

        if (! $payoutDetails && $payout->store) {
            $payoutDetails = $this->payoutMethods->buildSnapshot($payout->store);
        }

        return response()->json([
            'payout' => $payout,
            'payout_details' => $payoutDetails,
        ]);
    }

    /**
     * Create a manual payout batch for a store from eligible unpaid orders.
     */
    public function createBatch(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'pharmacy_store_id' => 'required|integer|exists:pharmacy_stores,id',
        ]);

        $store = PharmacyStore::query()->findOrFail($validated['pharmacy_store_id']);
        $batch = $this->payouts->createBatch($store);

        if (! $batch) {
            return response()->json([
                'message' => 'No eligible orders, pending balance is below the minimum, or branch payout details are incomplete.',
            ], 422);
        }

        return response()->json([
            'successMessage' => 'Payout batch created.',
            'payout' => $batch,
        ], 201);
    }

    /**
     * Mark a pending payout batch as paid with a payment reference.
     */
    public function markPaid(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'reference_no' => 'required|string|max:100',
        ]);

        $payout = PharmacyStorePayout::query()->findOrFail($id);

        if ($payout->status === 'paid') {
            return response()->json(['message' => 'Payout is already marked paid.'], 422);
        }

        if ($payout->status === 'cancelled') {
            return response()->json(['message' => 'Cancelled payouts cannot be marked paid.'], 422);
        }

        $payout = $this->payouts->markPaid(
            $payout,
            $validated['reference_no'],
            (int) auth()->id(),
        );

        return response()->json([
            'successMessage' => 'Payout marked as paid.',
            'payout' => $payout,
        ]);
    }

    /**
     * Cancel a non-paid payout batch and release its orders.
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'notes' => 'nullable|string|max:1000',
        ]);

        $payout = PharmacyStorePayout::query()->findOrFail($id);

        if ($payout->status === 'paid') {
            return response()->json(['message' => 'Paid payouts cannot be cancelled.'], 422);
        }

        $payout = $this->payouts->cancelBatch($payout, $validated['notes'] ?? null);

        return response()->json([
            'successMessage' => 'Payout batch cancelled.',
            'payout' => $payout,
        ]);
    }

    /**
     * Active stores dropdown options for creating a payout batch.
     */
    public function storeOptions(): JsonResponse
    {
        $stores = PharmacyStore::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'branch_code']);

        return response()->json(['stores' => $stores]);
    }
}
