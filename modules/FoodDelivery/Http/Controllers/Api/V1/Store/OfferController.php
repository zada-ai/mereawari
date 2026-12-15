<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\FoodPromoCode;
use Modules\FoodDelivery\Models\FoodStoreOffer;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Store-Api-Offers
 *
 * Store mobile CRUD for branch offers linked to promo codes.
 */
class OfferController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * OfferController constructor.
     *
     * @param StorePortalContext $portal
     */
    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    /**
     * Paginated list of offers for the active branch.
     */
    public function index(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePromos($portal);

        $store = $this->portal->resolveCurrentStore();
        $query = FoodStoreOffer::query()
            ->with('promoCode:id,code,type,value,min_order_value,active')
            ->where('food_store_id', $store->id)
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

        $perPage = in_array((int) $request->input('limit', $request->input('per_page', 10)), [10, 25, 50, 100], true)
            ? (int) $request->input('limit', $request->input('per_page', 10))
            : 10;

        $results = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $results->items(),
            'meta' => $this->paginationMeta($results),
        ]);
    }

    /**
     * Create an offer linked to a branch promo code.
     */
    public function store(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePromos($portal);
        $this->denyIfDemo();

        $store = $this->portal->resolveCurrentStore();
        $validated = $this->validateOfferRequest($request, $store->id);
        $validated['food_store_id'] = $store->id;

        $offer = FoodStoreOffer::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Offer created successfully.',
            'data' => ['offer' => $offer->load('promoCode:id,code')],
        ], 201);
    }

    /**
     * Update an offer belonging to the active branch.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePromos($portal);
        $this->denyIfDemo();

        $store = $this->portal->resolveCurrentStore();
        $offer = FoodStoreOffer::where('food_store_id', $store->id)->findOrFail($id);
        $validated = $this->validateOfferRequest($request, $store->id);
        $validated['food_store_id'] = $store->id;

        $offer->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Offer updated successfully.',
            'data' => ['offer' => $offer->fresh()->load('promoCode:id,code')],
        ]);
    }

    /**
     * Delete an offer belonging to the active branch.
     */
    public function destroy(int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePromos($portal);
        $this->denyIfDemo();

        $store = $this->portal->resolveCurrentStore();
        FoodStoreOffer::where('food_store_id', $store->id)->findOrFail($id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Offer deleted successfully.',
        ]);
    }

    /** Validate offer payload and copy discount fields from the linked promo. */
    private function validateOfferRequest(Request $request, int $storeId): array
    {
        $validated = $request->validate([
            'food_promo_code_id' => 'required|integer|exists:food_promo_codes,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'active' => 'nullable|boolean',
        ]);

        $promo = FoodPromoCode::query()
            ->where('id', $validated['food_promo_code_id'])
            ->where('store_id', $storeId)
            ->first();

        if (! $promo) {
            throw ValidationException::withMessages([
                'food_promo_code_id' => 'Select a promo code that belongs to this restaurant.',
            ]);
        }

        return [
            'food_promo_code_id' => $promo->id,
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
