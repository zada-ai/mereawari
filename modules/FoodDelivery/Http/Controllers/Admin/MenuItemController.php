<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuCategory;
use Modules\FoodDelivery\Models\MenuItem;

/**
 * @group Food-Admin-Menu-Items
 *
 * CRUD for store menu items in the admin panel.
 */
class MenuItemController extends Controller
{
    /**
     * Render the create-menu-item form Inertia page.
     */
    public function create(Request $request, int $storeId): Response
    {
        $store = FoodStore::findOrFail($storeId);
        $categories = MenuCategory::query()
            ->where('food_store_id', $storeId)
            ->where('active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        return Inertia::render('food-delivery/admin/stores/menu/item-form', [
            'store' => $store,
            'categories' => $categories,
            'selectedCategoryId' => $request->integer('category_id') ?: null,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the edit-menu-item form Inertia page.
     */
    public function edit(int $storeId, int $id): Response
    {
        $store = FoodStore::findOrFail($storeId);
        $item = MenuItem::query()
            ->where('food_store_id', $storeId)
            ->findOrFail($id);

        $categories = MenuCategory::query()
            ->where('food_store_id', $storeId)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        return Inertia::render('food-delivery/admin/stores/menu/item-form', [
            'store' => $store,
            'item' => $item,
            'categories' => $categories,
            'selectedCategoryId' => $item->food_menu_category_id,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Create a new menu item for a store.
     */
    public function store(Request $request, int $storeId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        FoodStore::findOrFail($storeId);

        $validated = $this->validateItem($request, $storeId);

        if ($request->hasFile('image')) {
            $validated['image'] = $this->storeImage($request->file('image'));
        }

        $item = MenuItem::create($validated);

        return response()->json([
            'successMessage' => 'Menu item created successfully.',
            'item' => $item,
            'customizeUrl' => '/food-delivery/admin/stores/'.$storeId.'/menu/items/'.$item->id.'/customize',
        ], 201);
    }

    /**
     * Update an existing menu item.
     */
    public function update(Request $request, int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $item = MenuItem::query()
            ->where('food_store_id', $storeId)
            ->findOrFail($id);

        $validated = $this->validateItem($request, $storeId, $id);

        if ($request->boolean('remove_image') && $item->image) {
            $this->deleteImage($item->image);
            $validated['image'] = null;
        }

        if ($request->hasFile('image')) {
            if ($item->image) {
                $this->deleteImage($item->image);
            }
            $validated['image'] = $this->storeImage($request->file('image'));
        }

        $item->update($validated);

        return response()->json([
            'successMessage' => 'Menu item updated successfully.',
            'item' => $item->fresh(),
        ]);
    }

    /**
     * Delete a menu item and its image.
     */
    public function destroy(int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $item = MenuItem::query()
            ->where('food_store_id', $storeId)
            ->findOrFail($id);

        if ($item->image) {
            $this->deleteImage($item->image);
        }

        $item->delete();

        return response()->json([
            'successMessage' => 'Menu item deleted successfully.',
        ]);
    }

    /**
     * Toggle menu item active or availability status.
     */
    public function updateStatus(Request $request, int $storeId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:food_menu_items,id',
            'field' => 'required|string|in:active,is_available',
            'status' => 'required|boolean',
        ]);

        $item = MenuItem::query()
            ->where('food_store_id', $storeId)
            ->findOrFail($validated['id']);

        $item->update([$validated['field'] => $validated['status']]);

        return response()->json([
            'successMessage' => 'Item status updated successfully.',
        ]);
    }

    /** Validate and normalize menu item create/update payload for a store. */
    private function validateItem(Request $request, int $storeId, ?int $itemId = null): array
    {
        $validated = $request->validate([
            'food_menu_category_id' => 'required|integer|exists:food_menu_categories,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'base_price' => 'required|numeric|min:0',
            'food_type' => 'required|string|in:veg,non_veg,egg',
            'is_available' => 'nullable|boolean',
            'preparation_time_mins' => 'nullable|integer|min:1',
            'sort_order' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
            'image' => 'nullable|image|max:2048',
            'remove_image' => 'nullable|boolean',
        ]);

        $categoryExists = MenuCategory::query()
            ->where('food_store_id', $storeId)
            ->where('id', $validated['food_menu_category_id'])
            ->exists();

        if (! $categoryExists) {
            abort(422, 'Category does not belong to this branch.');
        }

        return [
            'food_menu_category_id' => $validated['food_menu_category_id'],
            'food_store_id' => $storeId,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'base_price' => $validated['base_price'],
            'food_type' => $validated['food_type'],
            'is_available' => filter_var($request->input('is_available', true), FILTER_VALIDATE_BOOLEAN),
            'preparation_time_mins' => $validated['preparation_time_mins'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /** Persist a menu item image upload and return its filename. */
    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/food/menu-items', $filename, 'local');

        return $filename;
    }

    /** Remove a previously stored menu item image file. */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/food/menu-items/'.$filename);
    }
}
