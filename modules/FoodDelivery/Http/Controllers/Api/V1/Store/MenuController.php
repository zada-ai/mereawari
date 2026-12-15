<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\MenuCategory;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Store-Api-Menu
 *
 * Store mobile menu list and category/item CRUD for the active branch.
 */
class MenuController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * MenuController constructor.
     *
     * @param StorePortalContext $portal
     */
    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    /**
     * Return menu categories with items for the active branch.
     */
    public function index(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);

        $store = $this->portal->resolveCurrentStore();

        $categories = MenuCategory::query()
            ->where('food_store_id', $store->id)
            ->with(['items' => fn ($q) => $q->withCount(['variantGroups', 'addons'])->orderBy('sort_order')])
            ->withCount('items')
            ->orderBy('sort_order')
            ->get();

        return $this->success(['categories' => $categories]);
    }

    /**
     * Create a menu category for the active branch.
     */
    public function storeCategory(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);
        $this->denyIfDemo();

        $storeId = $this->portal->resolveCurrentStore()->id;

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
            'success' => true,
            'message' => 'Menu category created successfully.',
            'data' => ['category' => $category],
        ], 201);
    }

    /**
     * Update a menu category belonging to the active branch.
     */
    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);
        $this->denyIfDemo();

        $storeId = $this->portal->resolveCurrentStore()->id;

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
            'success' => true,
            'message' => 'Menu category updated successfully.',
            'data' => ['category' => $category->fresh()],
        ]);
    }

    /**
     * Delete a menu category belonging to the active branch.
     */
    public function destroyCategory(int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);
        $this->denyIfDemo();

        $category = MenuCategory::query()
            ->where('food_store_id', $this->portal->resolveCurrentStore()->id)
            ->findOrFail($id);

        $category->delete();

        return response()->json([
            'success' => true,
            'message' => 'Menu category deleted successfully.',
        ]);
    }

    /**
     * Toggle active status for a menu category on the active branch.
     *
     * @bodyParam id integer required Category id.
     * @bodyParam status boolean required Active flag.
     */
    public function toggleCategory(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);
        $this->denyIfDemo();

        $validated = $request->validate([
            'id' => 'required|integer|exists:food_menu_categories,id',
            'status' => 'required|boolean',
        ]);

        $category = MenuCategory::query()
            ->where('food_store_id', $this->portal->resolveCurrentStore()->id)
            ->findOrFail($validated['id']);

        $category->update(['active' => $validated['status']]);

        return response()->json([
            'success' => true,
            'message' => 'Category status updated successfully.',
            'data' => ['category' => $category->fresh()],
        ]);
    }

    /**
     * Create a menu item for the active branch.
     */
    public function storeItem(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);

        $storeId = $this->portal->resolveCurrentStore()->id;
        $validated = $this->validateItem($request, $storeId);

        if ($request->hasFile('image')) {
            $validated['image'] = $this->storeImage($request->file('image'));
        }

        $item = MenuItem::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Menu item created successfully.',
            'data' => ['item' => $item],
        ], 201);
    }

    /**
     * Update a menu item belonging to the active branch.
     */
    public function updateItem(Request $request, int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);

        $storeId = $this->portal->resolveCurrentStore()->id;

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
            'success' => true,
            'message' => 'Menu item updated successfully.',
            'data' => ['item' => $item->fresh()],
        ]);
    }

    /**
     * Delete a menu item belonging to the active branch.
     */
    public function destroyItem(int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);
        $this->denyIfDemo();

        $item = MenuItem::query()
            ->where('food_store_id', $this->portal->resolveCurrentStore()->id)
            ->findOrFail($id);

        if ($item->image) {
            $this->deleteImage($item->image);
        }

        $item->delete();

        return response()->json([
            'success' => true,
            'message' => 'Menu item deleted successfully.',
        ]);
    }

    /**
     * Toggle active or availability status for a menu item.
     *
     * @bodyParam id integer required Item id.
     * @bodyParam field string required Field to toggle (`active` or `is_available`).
     * @bodyParam status boolean required New value.
     */
    public function toggleItem(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);

        $validated = $request->validate([
            'id' => 'required|integer|exists:food_menu_items,id',
            'field' => 'required|string|in:active,is_available',
            'status' => 'required|boolean',
        ]);

        $item = MenuItem::query()
            ->where('food_store_id', $this->portal->resolveCurrentStore()->id)
            ->findOrFail($validated['id']);

        $item->update([$validated['field'] => $validated['status']]);

        return response()->json([
            'success' => true,
            'message' => 'Item status updated successfully.',
            'data' => ['item' => $item->fresh()],
        ]);
    }

    /** Validate menu item payload and ensure the category belongs to the branch. */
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

    /** Store a menu item image on the local disk and return its filename. */
    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/food/menu-items', $filename, 'local');

        return $filename;
    }

    /** Delete a menu item image from the local disk. */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/food/menu-items/'.$filename);
    }
}
