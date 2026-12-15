<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuCategory;

/**
 * @group Food-Admin-Menu-Categories
 *
 * CRUD for store menu categories in the admin panel.
 */
class MenuCategoryController extends Controller
{
    /**
     * Render the create-menu-category form Inertia page.
     */
    public function create(int $storeId): Response
    {
        $store = FoodStore::findOrFail($storeId);

        return Inertia::render('food-delivery/admin/stores/menu/category-form', [
            'store' => $store,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the edit-menu-category form Inertia page.
     */
    public function edit(int $storeId, int $id): Response
    {
        $store = FoodStore::findOrFail($storeId);
        $category = MenuCategory::query()
            ->where('food_store_id', $storeId)
            ->findOrFail($id);

        return Inertia::render('food-delivery/admin/stores/menu/category-form', [
            'store' => $store,
            'category' => $category,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Create a new menu category for a store.
     */
    public function store(Request $request, int $storeId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        FoodStore::findOrFail($storeId);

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
     * Update an existing menu category.
     */
    public function update(Request $request, int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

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
     * Delete a menu category.
     */
    public function destroy(int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $category = MenuCategory::query()
            ->where('food_store_id', $storeId)
            ->findOrFail($id);

        $category->delete();

        return response()->json([
            'successMessage' => 'Menu category deleted successfully.',
        ]);
    }

    /**
     * Toggle menu category active status.
     */
    public function updateStatus(Request $request, int $storeId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:food_menu_categories,id',
            'status' => 'required|boolean',
        ]);

        $category = MenuCategory::query()
            ->where('food_store_id', $storeId)
            ->findOrFail($validated['id']);

        $category->update(['active' => $validated['status']]);

        return response()->json([
            'successMessage' => 'Category status updated successfully.',
        ]);
    }
}
