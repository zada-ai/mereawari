<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Models\FoodPromoCode;
use Modules\FoodDelivery\Models\FoodStoreOffer;
use Modules\FoodDelivery\Models\MenuCategory;
use Modules\FoodDelivery\Models\MenuItem;

/**
 * @group Food-Store-Promo-Codes
 *
 * Store portal CRUD for branch-scoped promo codes and usage history.
 */
class PromoCodeController extends Controller
{
    use ResolvesStorePortal;

    /**
     * Render the promo codes index page.
     */
    public function index(): Response
    {
        $this->requirePromoAccess();

        return Inertia::render('food-delivery/store/promo-codes/index', $this->portalPageProps());
    }

    /**
     * Render the create promo code form page.
     */
    public function create(): Response
    {
        $store = $this->ownedStore();

        return Inertia::render('food-delivery/store/promo-codes/create', array_merge(
            $this->portalPageProps(),
            ['initial_menu' => $this->storeMenuData($store->id)]
        ));
    }

    /**
     * Render the edit promo code form page.
     */
    public function edit(int $id): Response
    {
        $store = $this->ownedStore();

        $promo = FoodPromoCode::with([
            'menuItems:id,name,food_menu_category_id,food_store_id',
            'menuCategories:id,name,food_store_id',
        ])
            ->where('store_id', $store->id)
            ->findOrFail($id);

        return Inertia::render('food-delivery/store/promo-codes/create', array_merge(
            $this->portalPageProps(),
            [
                'promo' => array_merge($promo->toArray(), [
                    'menu_item_ids' => $promo->menuItems->pluck('id')->values()->all(),
                    'category_ids'  => $promo->menuCategories->pluck('id')->values()->all(),
                ]),
                'initial_menu' => $this->storeMenuData($store->id),
            ]
        ));
    }

    /**
     * Paginated list of promo codes for the active branch.
     */
    public function list(Request $request): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        $store = $this->ownedStore();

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

        $perPage = (int) $request->input('limit', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);

        return response()->json([
            'results'   => $results->items(),
            'paginator' => $results,
        ]);
    }

    /**
     * Create a promo code scoped to the active branch.
     */
    public function store(Request $request): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $currentStore = $this->ownedStore();

        $validated = $this->validatePromoRequest($request);
        [$promoData, $menuItemIds, $categoryIds] = $this->splitPayload($validated);

        // Always force store_id to the current store — never trust the request.
        $promoData['store_id'] = $currentStore->id;

        $promo = FoodPromoCode::create($promoData);
        $promo->menuItems()->sync($menuItemIds);
        $promo->menuCategories()->sync($categoryIds);

        return response()->json([
            'successMessage' => 'Promo code created successfully.',
            'promo'          => $promo,
        ], 201);
    }

    /**
     * Update a promo code belonging to the active branch.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $currentStore = $this->ownedStore();

        $promo = FoodPromoCode::where('store_id', $currentStore->id)->findOrFail($id);

        $validated = $this->validatePromoRequest($request, $promo->id);
        [$promoData, $menuItemIds, $categoryIds] = $this->splitPayload($validated);

        // Ensure store_id cannot be changed.
        $promoData['store_id'] = $currentStore->id;

        $promo->fill($promoData)->save();
        $promo->menuItems()->sync($menuItemIds);
        $promo->menuCategories()->sync($categoryIds);

        return response()->json([
            'successMessage' => 'Promo code updated successfully.',
            'promo'          => $promo,
        ]);
    }

    /**
     * Delete a promo code and unlink it from related store offers.
     */
    public function destroy(int $id): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = $this->ownedStore();

        $promo = FoodPromoCode::where('store_id', $store->id)->findOrFail($id);
        FoodStoreOffer::where('food_promo_code_id', $promo->id)->update([
            'active' => false,
            'food_promo_code_id' => null,
        ]);
        $promo->delete();

        return response()->json(['successMessage' => 'Promo code deleted successfully.']);
    }

    /**
     * Toggle active status for a promo code on the active branch.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = $this->ownedStore();

        $validated = $request->validate([
            'id'     => 'required|integer|exists:food_promo_codes,id',
            'status' => 'required|boolean',
        ]);

        // Verify ownership before changing status.
        FoodPromoCode::where('store_id', $store->id)->findOrFail($validated['id']);

        FoodPromoCode::where('id', $validated['id'])->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Status updated successfully.']);
    }

    /**
     * Return items + categories for the current store (used by the Vue item picker).
     */
    public function storeMenu(): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        $store = $this->ownedStore();

        return response()->json($this->storeMenuData($store->id));
    }

    /**
     * Paginated usage history for a promo code on the active branch.
     */
    public function usages(int $id): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        $store = $this->ownedStore();
        $promo = FoodPromoCode::where('store_id', $store->id)->findOrFail($id);

        $usages = $promo->usages()
            ->with(['user:id,name,mobile', 'order:id,order_no,total_price,created_at'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'promo' => $promo,
            'results' => $usages->items(),
            'paginator' => $usages,
        ]);
    }

    // ─── helpers ───────────────────────────────────────────────────────────────

    /** Validate and normalize promo code create/update payload. */
    private function validatePromoRequest(Request $request, ?int $excludeId = null): array
    {
        $codeRule = 'required|string|max:50|unique:food_promo_codes,code'.($excludeId ? ','.$excludeId : '');

        $validated = $request->validate([
            'code'                => $codeRule,
            'type'                => 'required|in:percentage,flat',
            'value'               => 'required|numeric|min:0',
            'min_order_value'     => 'nullable|numeric|min:0',
            'max_discount_amount' => 'nullable|numeric|min:0',
            'total_uses_limit'    => 'nullable|integer|min:1',
            'per_user_limit'      => 'nullable|integer|min:1',
            'discount_target'     => 'nullable|in:order,items',
            'menu_item_ids'       => 'nullable|array',
            'menu_item_ids.*'     => 'integer|exists:food_menu_items,id',
            'category_ids'        => 'nullable|array',
            'category_ids.*'      => 'integer|exists:food_menu_categories,id',
            'starts_at'           => 'nullable|date',
            'ends_at'             => 'nullable|date|after_or_equal:starts_at',
            'active'              => 'nullable|boolean',
        ]);

        return array_merge($validated, [
            'code'            => strtoupper(trim($validated['code'])),
            'min_order_value' => $validated['min_order_value'] ?? 0,
            'per_user_limit'  => $validated['per_user_limit'] ?? 1,
            'discount_target' => $validated['discount_target'] ?? 'order',
            'active'          => $request->boolean('active', true),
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
     * Active categories and items for the Vue promo item/category picker.
     *
     * @return array{categories: array, items: array}
     */
    private function storeMenuData(int $storeId): array
    {
        $categories = MenuCategory::query()
            ->where('food_store_id', $storeId)
            ->where('active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name'])
            ->toArray();

        $items = MenuItem::query()
            ->where('food_store_id', $storeId)
            ->where('active', true)
            ->orderBy('food_menu_category_id')
            ->orderBy('sort_order')
            ->get(['id', 'name', 'food_menu_category_id'])
            ->toArray();

        return [
            'categories' => $categories,
            'items'      => $items,
        ];
    }
}
