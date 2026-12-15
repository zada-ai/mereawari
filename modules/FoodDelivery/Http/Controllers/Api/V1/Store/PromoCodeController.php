<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\FoodPromoCode;
use Modules\FoodDelivery\Models\FoodStoreOffer;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Store-Api-Promo-Codes
 *
 * Store mobile CRUD for branch-scoped promo codes.
 */
class PromoCodeController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * PromoCodeController constructor.
     *
     * @param StorePortalContext $portal
     */
    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    /**
     * Paginated list of promo codes for the active branch.
     */
    public function index(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePromos($portal);

        $store = $this->portal->resolveCurrentStore();

        $query = FoodPromoCode::withCount(['usages', 'menuItems', 'menuCategories'])
            ->withSum('usages as total_discount_given', 'discount_applied')
            ->withMax('usages as last_used_at', 'created_at')
            ->where('store_id', $store->id)
            ->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('code', 'like', '%'.$search.'%');
        }

        if ($request->filled('status')) {
            $query->where('active', (int) $request->input('status') === 1);
        }

        $perPage = (int) $request->input('limit', $request->input('per_page', 10));
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $results->items(),
            'meta' => $this->paginationMeta($results),
        ]);
    }

    /**
     * Single promo code with its targeted item/category ids, for editing.
     */
    public function show(int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePromos($portal);

        $store = $this->portal->resolveCurrentStore();

        $promo = FoodPromoCode::with([
            'menuItems:id,name,food_menu_category_id,food_store_id',
            'menuCategories:id,name,food_store_id',
        ])->where('store_id', $store->id)->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => [
                'promo' => array_merge($promo->toArray(), [
                    'menu_item_ids' => $promo->menuItems->pluck('id')->values()->all(),
                    'category_ids' => $promo->menuCategories->pluck('id')->values()->all(),
                ]),
            ],
        ]);
    }

    /**
     * Create a promo code scoped to the active branch.
     */
    public function store(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePromos($portal);
        $this->denyIfDemo();

        $currentStore = $this->portal->resolveCurrentStore();

        $validated = $this->validatePromoRequest($request);
        [$promoData, $menuItemIds, $categoryIds] = $this->splitPayload($validated);

        $promoData['store_id'] = $currentStore->id;

        $promo = FoodPromoCode::create($promoData);
        $promo->menuItems()->sync($menuItemIds);
        $promo->menuCategories()->sync($categoryIds);

        return response()->json([
            'success' => true,
            'message' => 'Promo code created successfully.',
            'data' => ['promo' => $promo],
        ], 201);
    }

    /**
     * Update a promo code belonging to the active branch.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePromos($portal);
        $this->denyIfDemo();

        $currentStore = $this->portal->resolveCurrentStore();

        $promo = FoodPromoCode::where('store_id', $currentStore->id)->findOrFail($id);

        $validated = $this->validatePromoRequest($request, $promo->id);
        [$promoData, $menuItemIds, $categoryIds] = $this->splitPayload($validated);

        $promoData['store_id'] = $currentStore->id;

        $promo->fill($promoData)->save();
        $promo->menuItems()->sync($menuItemIds);
        $promo->menuCategories()->sync($categoryIds);

        return response()->json([
            'success' => true,
            'message' => 'Promo code updated successfully.',
            'data' => ['promo' => $promo],
        ]);
    }

    /**
     * Delete a promo code and unlink it from related store offers.
     */
    public function destroy(int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePromos($portal);
        $this->denyIfDemo();

        $store = $this->portal->resolveCurrentStore();

        $promo = FoodPromoCode::where('store_id', $store->id)->findOrFail($id);
        FoodStoreOffer::where('food_promo_code_id', $promo->id)->update([
            'active' => false,
            'food_promo_code_id' => null,
        ]);
        $promo->delete();

        return response()->json([
            'success' => true,
            'message' => 'Promo code deleted successfully.',
        ]);
    }

    /** Validate and normalize promo code create/update payload. */
    private function validatePromoRequest(Request $request, ?int $excludeId = null): array
    {
        $codeRule = 'required|string|max:50|unique:food_promo_codes,code'.($excludeId ? ','.$excludeId : '');

        $validated = $request->validate([
            'code' => $codeRule,
            'type' => 'required|in:percentage,flat',
            'value' => 'required|numeric|min:0',
            'min_order_value' => 'nullable|numeric|min:0',
            'max_discount_amount' => 'nullable|numeric|min:0',
            'total_uses_limit' => 'nullable|integer|min:1',
            'per_user_limit' => 'nullable|integer|min:1',
            'discount_target' => 'nullable|in:order,items',
            'menu_item_ids' => 'nullable|array',
            'menu_item_ids.*' => 'integer|exists:food_menu_items,id',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'integer|exists:food_menu_categories,id',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'active' => 'nullable|boolean',
        ]);

        return array_merge($validated, [
            'code' => strtoupper(trim($validated['code'])),
            'min_order_value' => $validated['min_order_value'] ?? 0,
            'per_user_limit' => $validated['per_user_limit'] ?? 1,
            'discount_target' => $validated['discount_target'] ?? 'order',
            'active' => $request->boolean('active', true),
        ]);
    }

    /**
     * Separate pivot arrays from the model payload.
     *
     * @return array{0: array, 1: array<int>, 2: array<int>}
     */
    private function splitPayload(array $validated): array
    {
        $menuItemIds = array_map('intval', $validated['menu_item_ids'] ?? []);
        $categoryIds = array_map('intval', $validated['category_ids'] ?? []);

        $promoData = array_diff_key($validated, array_flip(['menu_item_ids', 'category_ids', 'store_id']));

        return [$promoData, $menuItemIds, $categoryIds];
    }

    /**
     * Paginated usage history for a promo code on the active branch.
     */
    public function usages(int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStorePromos($portal);

        $store = $this->portal->resolveCurrentStore();
        $promo = FoodPromoCode::where('store_id', $store->id)->findOrFail($id);

        $usages = $promo->usages()
            ->with(['user:id,name,mobile', 'order:id,order_no,total_price,created_at'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => [
                'promo' => $promo,
                'usages' => $usages->items(),
            ],
            'meta' => $this->paginationMeta($usages),
        ]);
    }
}
