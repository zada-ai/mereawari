<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Models\FoodPromoCode;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStoreOffer;
use Modules\FoodDelivery\Models\MenuCategory;
use Modules\FoodDelivery\Models\MenuItem;

/**
 * @group Food-Admin-PromoCodes
 *
 * CRUD and status management for food delivery promo codes.
 */
class PromoCodeController extends Controller
{
    /**
     * Render the promo codes list Inertia page.
     */
    public function index(): Response
    {
        return Inertia::render('food-delivery/admin/promo-codes/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the create promo code Inertia form page.
     */
    public function create(): Response
    {
        return Inertia::render('food-delivery/admin/promo-codes/create', [
            'stores' => $this->storeOptions(),
        ]);
    }

    /**
     * Render the edit promo code Inertia form page with linked items/categories.
     */
    public function edit(int $id): Response
    {
        $promo = FoodPromoCode::with([
            'menuItems:id,name,food_menu_category_id,food_store_id',
            'menuCategories:id,name,food_store_id',
        ])->findOrFail($id);

        // Determine the browse-store for the item picker (use the first linked item's store, or promo's store).
        $browseStoreId = null;
        if ($promo->menuItems->isNotEmpty()) {
            $browseStoreId = $promo->menuItems->first()->food_store_id;
        } elseif ($promo->menuCategories->isNotEmpty()) {
            $browseStoreId = $promo->menuCategories->first()->food_store_id;
        } elseif ($promo->store_id) {
            $browseStoreId = $promo->store_id;
        }

        return Inertia::render('food-delivery/admin/promo-codes/create', [
            'promo'           => array_merge($promo->toArray(), [
                'menu_item_ids'  => $promo->menuItems->pluck('id')->values()->all(),
                'category_ids'   => $promo->menuCategories->pluck('id')->values()->all(),
                'browse_store_id' => $browseStoreId,
            ]),
            'stores'          => $this->storeOptions(),
            'initial_menu'    => $browseStoreId ? $this->storeMenuData((int) $browseStoreId) : null,
        ]);
    }

    /**
     * Return a filtered, paginated JSON list of promo codes for the admin table.
     */
    public function list(Request $request): JsonResponse
    {
        $query = FoodPromoCode::with('store:id,name')
            ->withCount(['usages', 'menuItems', 'menuCategories'])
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
     * Create a new promo code and sync menu item/category pivots.
     */
    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $this->validatePromoRequest($request);
        [$promoData, $menuItemIds, $categoryIds] = $this->splitPayload($validated);

        $promo = FoodPromoCode::create($promoData);
        $promo->menuItems()->sync($menuItemIds);
        $promo->menuCategories()->sync($categoryIds);

        return response()->json([
            'successMessage' => 'Promo code created successfully.',
            'promo'          => $promo,
        ], 201);
    }

    /**
     * Update an existing promo code and sync menu item/category pivots.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $promo    = FoodPromoCode::findOrFail($id);
        $validated = $this->validatePromoRequest($request, $promo->id);
        [$promoData, $menuItemIds, $categoryIds] = $this->splitPayload($validated);

        $promo->fill($promoData)->save();
        $promo->menuItems()->sync($menuItemIds);
        $promo->menuCategories()->sync($categoryIds);

        return response()->json([
            'successMessage' => 'Promo code updated successfully.',
            'promo'          => $promo,
        ]);
    }

    /**
     * Delete a promo code and detach linked store offers.
     */
    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $promo = FoodPromoCode::findOrFail($id);
        FoodStoreOffer::where('food_promo_code_id', $promo->id)->update([
            'active' => false,
            'food_promo_code_id' => null,
        ]);
        $promo->delete();

        return response()->json(['successMessage' => 'Promo code deleted successfully.']);
    }

    /**
     * Toggle active status for a promo code.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id'     => 'required|integer|exists:food_promo_codes,id',
            'status' => 'required|boolean',
        ]);

        FoodPromoCode::where('id', $validated['id'])->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Status updated successfully.']);
    }

    /**
     * Return items + categories for a store (used by the Vue picker via AJAX).
     */
    public function storeMenu(int $storeId): JsonResponse
    {
        return response()->json($this->storeMenuData($storeId));
    }

    // ─── helpers ───────────────────────────────────────────────────────────────

    /**
     * Validate and normalize promo create/update request payload.
     */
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
            'store_id'            => 'nullable|integer|exists:food_stores,id',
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

        $promoData = array_diff_key($validated, array_flip(['menu_item_ids', 'category_ids']));

        return [$promoData, $menuItemIds, $categoryIds];
    }

    /**
     * Active stores for promo form select options.
     */
    private function storeOptions(): array
    {
        return FoodStore::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->toArray();
    }

    /**
     * Categories and items for a store (item/category picker data).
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
