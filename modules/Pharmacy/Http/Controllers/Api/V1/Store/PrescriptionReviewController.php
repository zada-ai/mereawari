<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Models\PharmacyPrescription;
use Modules\Pharmacy\Services\PharmacyPrescriptionService;
use Modules\Pharmacy\Services\StorePortalContext;

/**
 * @group Pharmacy-Store-Api-Prescriptions
 *
 * Mobile mirror of the web store-portal prescription review — same
 * PharmacyPrescriptionService::review() call, scoped to the active branch.
 */
class PrescriptionReviewController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly PharmacyPrescriptionService $prescriptions,
        private readonly StorePortalContext $portal,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizePrescriptions($portal);

        $store = $this->portal->resolveCurrentStore();

        $validated = $request->validate([
            'status' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = min(max((int) ($validated['per_page'] ?? 20), 1), 50);

        $paginator = PharmacyPrescription::query()
            ->with(['user:id,name,mobile', 'order:id,order_no,status,pharmacy_store_id', 'items.product:id,name,sku'])
            ->whereHas('order', fn ($q) => $q->where('pharmacy_store_id', $store->id))
            ->when(! empty($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(! empty($validated['search']), function ($q) use ($validated) {
                $search = $validated['search'];
                $q->where(function ($inner) use ($search) {
                    $inner->whereHas('order', fn ($order) => $order->where('order_no', 'like', '%'.$search.'%'))
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$search.'%')->orWhere('mobile', 'like', '%'.$search.'%'));
                });
            })
            ->latest()
            ->paginate($perPage);

        $paginator->getCollection()->transform(fn (PharmacyPrescription $prescription) => $this->presentSummary($prescription));

        return response()->json(['success' => true, 'data' => $paginator->items(), 'meta' => $this->paginationMeta($paginator)]);
    }

    public function show(string $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizePrescriptions($portal);

        return $this->success($this->presentDetail($this->findForStore($id)));
    }

    public function review(Request $request, string $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizePrescriptions($portal);
        $this->denyIfDemo();

        $prescription = $this->findForStore($id);

        $validated = $request->validate([
            'approvals' => ['required', 'array', 'min:1'],
            'approvals.*.item_id' => ['required', 'integer'],
            'approvals.*.quantity_approved' => ['required', 'integer', 'min:0'],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $approvals = collect($validated['approvals'])->pluck('quantity_approved', 'item_id')->all();

        $prescription = $this->prescriptions->review(
            $prescription,
            $approvals,
            (int) auth()->id(),
            $validated['rejection_reason'] ?? null
        );

        $prescription->load(['user:id,name,mobile', 'order:id,order_no,status', 'items.product:id,name,sku']);

        return $this->success($this->presentDetail($prescription));
    }

    private function findForStore(string $id): PharmacyPrescription
    {
        $store = $this->portal->resolveCurrentStore();

        return PharmacyPrescription::query()
            ->with(['user:id,name,mobile,email', 'order:id,order_no,status,pharmacy_store_id', 'items.product:id,name,sku,generic_name,strength,requires_prescription'])
            ->whereHas('order', fn ($q) => $q->where('pharmacy_store_id', $store->id))
            ->findOrFail($id);
    }

    private function presentSummary(PharmacyPrescription $prescription): array
    {
        return [
            'id' => $prescription->id,
            'status' => $prescription->status,
            'created_at' => $prescription->created_at?->toDateTimeString(),
            'verified_at' => $prescription->verified_at?->toDateTimeString(),
            'user' => $prescription->user ? ['name' => $prescription->user->name, 'mobile' => $prescription->user->mobile] : null,
            'order' => $prescription->order ? [
                'id' => $prescription->order->id,
                'order_no' => $prescription->order->order_no,
                'status' => $prescription->order->status?->value,
                'status_label' => $prescription->order->status?->label(),
            ] : null,
            'item_count' => $prescription->items->count(),
        ];
    }

    private function presentDetail(PharmacyPrescription $prescription): array
    {
        return array_merge($this->presentSummary($prescription), [
            'file_url' => $prescription->fileUrl(),
            'rejection_reason' => $prescription->rejection_reason,
            'items' => $prescription->items->map(fn ($item) => [
                'id' => $item->id,
                'quantity_requested' => $item->quantity_requested,
                'quantity_approved' => $item->quantity_approved,
                'product' => $item->product ? [
                    'id' => $item->product->id,
                    'name' => $item->product->name,
                    'sku' => $item->product->sku,
                    'generic_name' => $item->product->generic_name,
                    'strength' => $item->product->strength,
                ] : null,
            ])->all(),
        ]);
    }
}
