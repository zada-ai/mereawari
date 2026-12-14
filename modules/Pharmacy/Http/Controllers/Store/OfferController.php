<?php

namespace Modules\Pharmacy\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Pharmacy\Models\PharmacyPromoCode;
use Modules\Pharmacy\Models\PharmacyStoreOffer;

/**
 * @group Pharmacy-Store-Offers
 *
 * Store portal CRUD for branch offers linked to promo codes.
 */
class OfferController extends Controller
{
    use ResolvesStorePortal;

    /**
     * Render the offers index page.
     */
    public function index(): Response
    {
        $this->requirePromoAccess();

        return Inertia::render('pharmacy-delivery/store/offers/index', $this->portalPageProps());
    }

    /**
     * Render the create offer form page.
     */
    public function create(): Response
    {
        $this->requirePromoAccess();
        $store = $this->ownedStore();

        return Inertia::render('pharmacy-delivery/store/offers/create', array_merge(
            $this->portalPageProps(),
            ['promos' => $this->storePromoOptions($store->id)]
        ));
    }

    /**
     * Render the edit offer form page.
     */
    public function edit(int $id): Response
    {
        $this->requirePromoAccess();
        $store = $this->ownedStore();
        $offer = PharmacyStoreOffer::with('promoCode:id,code,type,value,min_order_value,starts_at,ends_at,active')
            ->where('pharmacy_store_id', $store->id)
            ->findOrFail($id);

        return Inertia::render('pharmacy-delivery/store/offers/create', array_merge(
            $this->portalPageProps(),
            [
                'offer' => $offer,
                'promos' => $this->storePromoOptions($store->id),
            ]
        ));
    }

    /**
     * Paginated list of offers for the active branch.
     */
    public function list(Request $request): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $store = $this->ownedStore();
        $query = PharmacyStoreOffer::query()
            ->with('promoCode:id,code,type,value,min_order_value,active')
            ->where('pharmacy_store_id', $store->id)
            ->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%'.$search.'%')
                    ->orWhereHas('promoCode', fn ($pq) => $pq->where('code', 'like', '%'.$search.'%'));
            });
        }

        if ($request->filled('status')) {
            $query->where('active', (int) $request->input('status') === 1);
        }

        $perPage = in_array((int) $request->input('limit', 10), [10, 25, 50, 100], true)
            ? (int) $request->input('limit', 10)
            : 10;

        $results = $query->paginate($perPage);

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    /**
     * Create an offer linked to a branch promo code.
     */
    public function store(Request $request): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = $this->ownedStore();
        $validated = $this->validateOfferRequest($request, $store->id);
        $validated['pharmacy_store_id'] = $store->id;

        $offer = PharmacyStoreOffer::create($validated);

        return response()->json([
            'successMessage' => 'Offer created successfully.',
            'offer' => $offer->load('promoCode:id,code'),
        ], 201);
    }

    /**
     * Update an offer belonging to the active branch.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = $this->ownedStore();
        $offer = PharmacyStoreOffer::where('pharmacy_store_id', $store->id)->findOrFail($id);
        $validated = $this->validateOfferRequest($request, $store->id);
        $validated['pharmacy_store_id'] = $store->id;

        $offer->update($validated);

        return response()->json([
            'successMessage' => 'Offer updated successfully.',
            'offer' => $offer->fresh()->load('promoCode:id,code'),
        ]);
    }

    /**
     * Delete an offer belonging to the active branch.
     */
    public function destroy(int $id): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = $this->ownedStore();
        PharmacyStoreOffer::where('pharmacy_store_id', $store->id)->findOrFail($id)->delete();

        return response()->json(['successMessage' => 'Offer deleted successfully.']);
    }

    /**
     * Toggle active status for an offer (requires a linked promo when activating).
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = $this->ownedStore();
        $validated = $request->validate([
            'id' => 'required|integer|exists:pharmacy_store_offers,id',
            'status' => 'required|boolean',
        ]);

        $offer = PharmacyStoreOffer::where('pharmacy_store_id', $store->id)
            ->findOrFail($validated['id']);

        if ($validated['status'] && ! $offer->pharmacy_promo_code_id) {
            throw ValidationException::withMessages([
                'status' => 'Link a promo code before activating this offer.',
            ]);
        }

        $offer->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Status updated successfully.']);
    }

    /**
     * Promo code options for the offer create/edit picker.
     *
     * @return list<array<string, mixed>>
     */
    private function storePromoOptions(int $storeId): array
    {
        return PharmacyPromoCode::query()
            ->where('store_id', $storeId)
            ->orderByDesc('id')
            ->get(['id', 'code', 'type', 'value', 'min_order_value', 'starts_at', 'ends_at', 'active'])
            ->map(fn (PharmacyPromoCode $promo) => [
                'id' => $promo->id,
                'code' => $promo->code,
                'type' => $promo->type,
                'value' => (float) $promo->value,
                'min_order_value' => (float) $promo->min_order_value,
                'starts_at' => optional($promo->starts_at)?->format('Y-m-d\TH:i'),
                'ends_at' => optional($promo->ends_at)?->format('Y-m-d\TH:i'),
                'active' => (bool) $promo->active,
            ])
            ->values()
            ->all();
    }

    /** Validate offer payload and copy discount fields from the linked promo. */
    private function validateOfferRequest(Request $request, int $storeId): array
    {
        $validated = $request->validate([
            'pharmacy_promo_code_id' => 'required|integer|exists:pharmacy_promo_codes,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'active' => 'nullable|boolean',
        ]);

        $promo = PharmacyPromoCode::query()
            ->where('id', $validated['pharmacy_promo_code_id'])
            ->where('store_id', $storeId)
            ->first();

        if (! $promo) {
            throw ValidationException::withMessages([
                'pharmacy_promo_code_id' => 'Select a promo code that belongs to this store.',
            ]);
        }

        return [
            'pharmacy_promo_code_id' => $promo->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'discount_type' => $promo->type === 'flat' ? 'flat' : 'percentage',
            'discount_value' => (float) $promo->value,
            'min_order_value' => (float) ($promo->min_order_value ?? 0),
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'active' => $request->boolean('active', true),
        ];
    }
}
