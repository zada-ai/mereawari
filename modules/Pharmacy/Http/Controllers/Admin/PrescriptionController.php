<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Models\PharmacyPrescription;
use Modules\Pharmacy\Services\PharmacyPrescriptionService;

/**
 * @group Pharmacy-Admin-Prescriptions
 *
 * Interim admin-side prescription review surface. The architecture plan scopes the real
 * verify/reject-by-a-pharmacist workflow to the store portal (gated by a canVerifyPrescriptions
 * capability on the Pharmacist staff role), but that portal doesn't exist yet in this
 * admin-panel-first phase. This page is built on the same PharmacyPrescriptionService the
 * store portal will call later, so nothing here is thrown away once that phase lands.
 */
class PrescriptionController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/prescriptions/index', [
            'statusOptions' => [
                ['value' => '', 'label' => 'All statuses'],
                ['value' => PharmacyPrescription::STATUS_PENDING, 'label' => 'Pending review'],
                ['value' => PharmacyPrescription::STATUS_VERIFIED, 'label' => 'Verified'],
                ['value' => PharmacyPrescription::STATUS_REJECTED, 'label' => 'Rejected'],
            ],
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $perPage = min(max((int) ($validated['per_page'] ?? 20), 1), 50);

        $paginator = PharmacyPrescription::query()
            ->with(['user:id,name,mobile', 'order:id,order_no,status,pharmacy_store_id', 'order.store:id,name', 'items.product:id,name,sku'])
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

        return response()->json($paginator);
    }

    public function show(string $id): JsonResponse
    {
        $prescription = PharmacyPrescription::query()
            ->with(['user:id,name,mobile,email', 'order:id,order_no,status,pharmacy_store_id', 'order.store:id,name', 'items.product:id,name,sku,generic_name,strength,requires_prescription'])
            ->findOrFail($id);

        return response()->json($this->presentDetail($prescription));
    }

    public function review(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $prescription = PharmacyPrescription::query()->findOrFail($id);

        $validated = $request->validate([
            'approvals' => ['required', 'array', 'min:1'],
            'approvals.*.item_id' => ['required', 'integer'],
            'approvals.*.quantity_approved' => ['required', 'integer', 'min:0'],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $approvals = collect($validated['approvals'])->pluck('quantity_approved', 'item_id')->all();

        $prescription = app(PharmacyPrescriptionService::class)->review(
            $prescription,
            $approvals,
            (int) auth()->id(),
            $validated['rejection_reason'] ?? null
        );

        $prescription->load(['user:id,name,mobile', 'order:id,order_no,status', 'items.product:id,name,sku']);

        return response()->json([
            'successMessage' => 'Prescription reviewed.',
            'prescription' => $this->presentDetail($prescription),
        ]);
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
                'store_name' => $prescription->order->store?->name,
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
