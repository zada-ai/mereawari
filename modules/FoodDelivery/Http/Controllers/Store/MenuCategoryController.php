<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Models\MenuCategory;

/**
 * @group Food-Store-Menu-Categories
 *
 * Store portal CRUD for menu categories on the active branch.
 */
class MenuCategoryController extends Controller
{
    use ResolvesStorePortal;

    /**
     * Render the create menu category form page.
     */
    public function create(): Response
    {
        $store = $this->ownedStore();

        return Inertia::render('food-delivery/store/menu/category-form', array_merge($this->portalPageProps(), [
            'store' => $store,
        ]));
    }

    /**
     * Render the edit menu category form page.
     */
    public function edit(int $id): Response
    {
        $store = $this->ownedStore();
        $category = MenuCategory::query()
            ->where('food_store_id', $store->id)
            ->findOrFail($id);

        return Inertia::render('food-delivery/store/menu/category-form', array_merge($this->portalPageProps(), [
            'store' => $store,
            'category' => $category,
        ]));
    }

    /**
     * Create a menu category for the active branch.
     */
    public function store(Request $request): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $storeId = $this->ownedStore()->id;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
        ]);

        $category = MenuCategory::create([
            'food_store_id' => $storeId,
            'name' => $validated['name'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
        ]);

        return response()->json([
            'successMessage' => 'Menu category created successfully.',
            'category' => $category,
        ], 201);
    }

    /**
     * Update a menu category belonging to the active branch.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $storeId = $this->ownedStore()->id;

        $category = MenuCategory::query()
            ->where('food_store_id', $storeId)
            ->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
        ]);

        $category->update([
            'name' => $validated['name'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
        ]);

        return response()->json([
            'successMessage' => 'Menu category updated successfully.',
            'category' => $category->fresh(),
        ]);
    }

    /**
     * Delete a menu category belonging to the active branch.
     */
    public function destroy(int $id): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $category = MenuCategory::query()
            ->where('food_store_id', $this->ownedStore()->id)
            ->findOrFail($id);

        $category->delete();

        return response()->json([
            'successMessage' => 'Menu category deleted successfully.',
        ]);
    }

    /**
     * Toggle active status for a menu category on the active branch.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:food_menu_categories,id',
            'status' => 'required|boolean',
        ]);

        $category = MenuCategory::query()
            ->where('food_store_id', $this->ownedStore()->id)
            ->findOrFail($validated['id']);

        $category->update(['active' => $validated['status']]);

        return response()->json([
            'successMessage' => 'Category status updated successfully.',
        ]);
    }
}
