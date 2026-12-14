<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Models\PharmacyCart;
use Modules\Pharmacy\Models\PharmacyPrescription;
use Modules\Pharmacy\Services\PharmacyPrescriptionService;

/**
 * @group Pharmacy-Api-Prescription
 *
 * Customer-facing prescription upload against the current cart — the new piece the
 * architecture plan (§10) calls for: upload happens pre-checkout, as soon as the cart
 * has a requires_prescription item, and PharmacyCheckoutService links it to the order
 * once placed.
 */
class PrescriptionController extends Controller
{
    use FormatsPharmacyApiResponse;

    public function __construct(private readonly PharmacyPrescriptionService $prescriptions)
    {
    }

    /** The current cart's not-yet-linked-to-an-order prescription, if any — lets the cart/checkout UI show "already attached". */
    public function pending(Request $request): JsonResponse
    {
        $cart = PharmacyCart::query()->where('user_id', $request->user()->id)->first();

        if (! $cart) {
            return $this->success(null);
        }

        $prescription = PharmacyPrescription::query()
            ->where('pharmacy_cart_id', $cart->id)
            ->whereNull('pharmacy_order_id')
            ->with('items.product')
            ->latest()
            ->first();

        return $this->success($prescription ? $this->present($prescription) : null);
    }

    /**
     * @bodyParam file file required Prescription image or PDF (max 10MB).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ]);

        $user = $request->user();
        $cart = PharmacyCart::query()->where('user_id', $user->id)->with('items.product')->first();

        if (! $cart || $cart->items->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Your cart is empty.'], 422);
        }

        $rxItems = $cart->items->filter(fn ($item) => (bool) $item->product?->requires_prescription);

        if ($rxItems->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Your cart has no items that require a prescription.'], 422);
        }

        $path = $validated['file']->store('uploads/pharmacy/prescriptions', 'local');

        $items = $rxItems->map(fn ($item) => [
            'pharmacy_product_id' => $item->pharmacy_product_id,
            'quantity_requested' => $item->quantity,
        ])->values()->all();

        $prescription = $this->prescriptions->upload($user, $path, $cart->id, null, $items);

        return $this->success($this->present($prescription), [], 201);
    }

    private function present(PharmacyPrescription $prescription): array
    {
        return [
            'id' => $prescription->id,
            'status' => $prescription->status,
            'file_url' => $prescription->fileUrl(),
            'items' => $prescription->items->map(fn ($item) => [
                'pharmacy_product_id' => $item->pharmacy_product_id,
                'product_name' => $item->product?->name,
                'quantity_requested' => $item->quantity_requested,
            ])->values()->all(),
        ];
    }
}
