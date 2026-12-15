<?php

namespace Modules\Grocery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Models\GroceryPromoCode;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Models\GroceryStoreOffer;

/**
 * @group Grocery-Admin-StoreOffers
 *
 * CRUD and status management for grocery store offer banners linked to promo codes.
 */
class GroceryStoreOfferController extends Controller
{
    /**
     * Render the store offers list Inertia page.
     */
    public function index(): Response
    {
        return Inertia::render('grocery-delivery/admin/store-offers/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the create offer Inertia form page.
     */
    public function create(): Response
    {
        return Inertia::render('grocery-delivery/admin/store-offers/create', [
            'stores' => $this->storeOptions(),
            'promos' => $this->promoOptions(),
        ]);
    }

    /**
     * Render the edit offer Inertia form page.
     */
    public function edit(int $id): Response
    {
        $offer = GroceryStoreOffer::findOrFail($id);

        return Inertia::render('grocery-delivery/admin/store-offers/create', [
            'offer' => $offer,
            'stores' => $this->storeOptions(),
            'promos' => $this->promoOptions(),
        ]);
    }

    /**
     * Return a filtered, paginated JSON list of offers for the admin table.
     */
    public function list(Request $request): JsonResponse
    {
        $query = GroceryStoreOffer::with(['store:id,name', 'promoCode:id,code'])
            ->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('title', 'like', '%'.$search.'%');
        }

        if ($request->filled('status')) {
            $query->where('active', (int) $request->input('status') === 1);
        }

        $perPage = (int) $request->input('limit', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    /**
     * Create a new store offer.
     */
    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $this->validateOfferRequest($request);

        $offer = GroceryStoreOffer::create($validated);

        return response()->json([
            'successMessage' => 'Store offer created successfully.',
            'offer' => $offer->load('promoCode:id,code'),
        ], 201);
    }

    /**
     * Update an existing store offer.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $offer = GroceryStoreOffer::findOrFail($id);
        $validated = $this->validateOfferRequest($request);

        $offer->update($validated);

        return response()->json([
            'successMessage' => 'Store offer updated successfully.',
            'offer' => $offer->fresh()->load('promoCode:id,code'),
        ]);
    }

    /**
     * Delete a store offer.
     */
    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        GroceryStoreOffer::findOrFail($id)->delete();

        return response()->json(['successMessage' => 'Store offer deleted successfully.']);
    }

    /**
     * Toggle active status for a store offer.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:grocery_store_offers,id',
            'status' => 'required|boolean',
        ]);

        $offer = GroceryStoreOffer::findOrFail($validated['id']);

        if ($validated['status'] && ! $offer->grocery_promo_code_id) {
            throw ValidationException::withMessages([
                'status' => 'Link a promo code before activating this offer.',
            ]);
        }

        $offer->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Store offer status updated successfully.']);
    }

    /**
     * Validate the offer request and derive discount fields from the linked promo.
     */
    private function validateOfferRequest(Request $request): array
    {
        $validated = $request->validate([
            'grocery_store_id' => 'required|integer|exists:grocery_stores,id',
            'grocery_promo_code_id' => 'required|integer|exists:grocery_promo_codes,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'active' => 'nullable|boolean',
        ]);

        $promo = GroceryPromoCode::query()
            ->where('id', $validated['grocery_promo_code_id'])
            ->where(function ($q) use ($validated) {
                $q->whereNull('store_id')->orWhere('store_id', $validated['grocery_store_id']);
            })
            ->first();

        if (! $promo) {
            throw ValidationException::withMessages([
                'grocery_promo_code_id' => 'Select a promo code that is global or belongs to this store.',
            ]);
        }

        return [
            'grocery_store_id' => $validated['grocery_store_id'],
            'grocery_promo_code_id' => $promo->id,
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

    /** Active stores for offer form select options. */
    private function storeOptions(): array
    {
        return GroceryStore::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->toArray();
    }

    /** Active promo codes for offer form select options. */
    private function promoOptions(): array
    {
        return GroceryPromoCode::query()
            ->where('active', true)
            ->orderByDesc('id')
            ->get(['id', 'code', 'type', 'value', 'min_order_value', 'store_id', 'starts_at', 'ends_at', 'active'])
            ->toArray();
    }
}
