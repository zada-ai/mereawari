<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStorePayout;
use Modules\FoodDelivery\Services\StorePayoutMethodService;
use Modules\FoodDelivery\Services\StorePayoutService;

/**
 * @group Food-Admin-Store-Payouts
 *
 * Admin UI and JSON endpoints for creating and settling store payout batches.
 */
class StorePayoutController extends Controller
{
    /**
     * StorePayoutController constructor.
     *
     * @param StorePayoutService $payouts
     * @param StorePayoutMethodService $payoutMethods
     */
    public function __construct(
        private readonly StorePayoutService $payouts,
        private readonly StorePayoutMethodService $payoutMethods,
    ) {
    }

    /**
     * Render the store payouts admin index page.
     */
    public function index(): Response
    {
        return Inertia::render('food-delivery/admin/payouts/index');
    }

    /**
     * Paginated list of payout batches, optionally filtered by status.
     */
    public function list(Request $request): JsonResponse
    {
        $status = $request->string('status')->toString();

        $paginator = FoodStorePayout::query()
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
     * Return a payout batch with store method details and linked orders.
     */
    public function show(int $id): JsonResponse
    {
        $payout = FoodStorePayout::query()
            ->with([
                'store:id,name,branch_code,food_store_payout_method_id',
                'store.payoutMethod:id,method_name',
                'store.payoutInfos.field:id,input_field_name,food_store_payout_method_id',
                'payoutOrders.order:id,order_no,store_net_amount,created_at,payment_opt',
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
            'food_store_id' => 'required|integer|exists:food_stores,id',
            'notes' => 'nullable|string|max:1000',
        ]);

        $store = FoodStore::query()->findOrFail($validated['food_store_id']);
        $batch = $this->payouts->createBatch($store, $validated['notes'] ?? 'Manual payout batch');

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
            'notes' => 'nullable|string|max:1000',
        ]);

        $payout = FoodStorePayout::query()->findOrFail($id);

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
            $validated['notes'] ?? null,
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

        $payout = FoodStorePayout::query()->findOrFail($id);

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
        $stores = FoodStore::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'branch_code']);

        return response()->json(['stores' => $stores]);
    }
}
