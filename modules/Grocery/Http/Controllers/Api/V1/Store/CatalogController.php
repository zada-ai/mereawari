<?php

namespace Modules\Grocery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Grocery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Models\GroceryCategory;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Services\StorePortalContext;

/**
 * @group Grocery-Store-Api-Catalog
 *
 * Store mobile catalog list and category/product CRUD for the active branch.
 * Mirrors FoodDelivery's MenuController, minus variant groups/addons (Grocery
 * products are flat SKUs — see GroceryProductAttribute for facets instead).
 */
class CatalogController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsGroceryApiResponse;

    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    public function index(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        $store = $this->portal->resolveCurrentStore();

        $categories = GroceryCategory::query()
            ->where('grocery_store_id', $store->id)
            ->with(['products' => fn ($q) => $q->with('productAttributes')->orderBy('sort_order')])
            ->withCount('products')
            ->orderBy('sort_order')
            ->get();

        return $this->success(['categories' => $categories]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);
        $this->denyIfDemo();

        $storeId = $this->portal->resolveCurrentStore()->id;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
        ]);

        $category = GroceryCategory::create([
            'grocery_store_id' => $storeId,
            'name' => $validated['name'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
        ]);

        return response()->json(['success' => true, 'message' => 'Category created successfully.', 'data' => ['category' => $category]], 201);
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);
        $this->denyIfDemo();

        $storeId = $this->portal->resolveCurrentStore()->id;
        $category = GroceryCategory::query()->where('grocery_store_id', $storeId)->findOrFail($id);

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

        return response()->json(['success' => true, 'message' => 'Category updated successfully.', 'data' => ['category' => $category->fresh()]]);
    }

    public function destroyCategory(int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);
        $this->denyIfDemo();

        $category = GroceryCategory::query()->where('grocery_store_id', $this->portal->resolveCurrentStore()->id)->findOrFail($id);
        $category->delete();

        return response()->json(['success' => true, 'message' => 'Category deleted successfully.']);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        $storeId = $this->portal->resolveCurrentStore()->id;
        $validated = $this->validateProduct($request, $storeId);

        if ($request->hasFile('image')) {
            $validated['image'] = $this->storeImage($request->file('image'));
        }

        $product = GroceryProduct::create($validated);

        return response()->json(['success' => true, 'message' => 'Product created successfully.', 'data' => ['product' => $product]], 201);
    }

    public function updateProduct(Request $request, int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        $storeId = $this->portal->resolveCurrentStore()->id;
        $product = GroceryProduct::query()->where('grocery_store_id', $storeId)->findOrFail($id);

        $validated = $this->validateProduct($request, $storeId, $id);

        if ($request->boolean('remove_image') && $product->image) {
            $this->deleteImage($product->image);
            $validated['image'] = null;
        }

        if ($request->hasFile('image')) {
            if ($product->image) {
                $this->deleteImage($product->image);
            }
            $validated['image'] = $this->storeImage($request->file('image'));
        }

        $product->update($validated);

        return response()->json(['success' => true, 'message' => 'Product updated successfully.', 'data' => ['product' => $product->fresh()]]);
    }

    public function destroyProduct(int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);
        $this->denyIfDemo();

        $product = GroceryProduct::query()->where('grocery_store_id', $this->portal->resolveCurrentStore()->id)->findOrFail($id);

        if ($product->image) {
            $this->deleteImage($product->image);
        }

        $product->delete();

        return response()->json(['success' => true, 'message' => 'Product deleted successfully.']);
    }

    /**
     * @bodyParam id integer required Product id.
     * @bodyParam field string required Field to toggle (`active`, `is_available`).
     * @bodyParam status boolean required New value.
     */
    public function toggleProduct(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        $validated = $request->validate([
            'id' => 'required|integer|exists:grocery_products,id',
            'field' => 'required|string|in:active,is_available',
            'status' => 'required|boolean',
        ]);

        $product = GroceryProduct::query()->where('grocery_store_id', $this->portal->resolveCurrentStore()->id)->findOrFail($validated['id']);
        $product->update([$validated['field'] => $validated['status']]);

        return response()->json(['success' => true, 'message' => 'Product status updated successfully.', 'data' => ['product' => $product->fresh()]]);
    }

    /**
     * @bodyParam id integer required Product id.
     * @bodyParam stock_qty integer required New stock quantity.
     */
    public function updateStock(Request $request): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        $validated = $request->validate([
            'id' => 'required|integer|exists:grocery_products,id',
            'stock_qty' => 'required|integer|min:0',
        ]);

        $product = GroceryProduct::query()->where('grocery_store_id', $this->portal->resolveCurrentStore()->id)->findOrFail($validated['id']);
        $product->update(['stock_qty' => $validated['stock_qty']]);

        return response()->json(['success' => true, 'message' => 'Stock updated successfully.', 'data' => ['product' => $product->fresh()]]);
    }

    private function validateProduct(Request $request, int $storeId, ?int $productId = null): array
    {
        $validated = $request->validate([
            'grocery_category_id' => 'required|integer|exists:grocery_categories,id',
            'sku' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'unit_of_measure' => 'required|string|in:'.implode(',', \Modules\Grocery\Models\GroceryProduct::UNITS),
            'unit_value' => 'required|numeric|min:0',
            'price' => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'stock_qty' => 'nullable|integer|min:0',
            'is_returnable' => 'nullable|boolean',
            'is_available' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
            'image' => 'nullable|image|max:2048',
            'remove_image' => 'nullable|boolean',
        ]);

        $categoryExists = GroceryCategory::query()->where('grocery_store_id', $storeId)->where('id', $validated['grocery_category_id'])->exists();
        if (! $categoryExists) {
            abort(422, 'Category does not belong to this branch.');
        }

        return [
            'grocery_category_id' => $validated['grocery_category_id'],
            'grocery_store_id' => $storeId,
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'unit_of_measure' => $validated['unit_of_measure'],
            'unit_value' => $validated['unit_value'],
            'price' => $validated['price'],
            'discount_price' => $validated['discount_price'] ?? null,
            'stock_qty' => $validated['stock_qty'] ?? 0,
            'is_returnable' => filter_var($request->input('is_returnable', false), FILTER_VALIDATE_BOOLEAN),
            'is_available' => filter_var($request->input('is_available', true), FILTER_VALIDATE_BOOLEAN),
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/grocery/products', $filename, 'local');

        return $filename;
    }

    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/grocery/products/'.$filename);
    }
}
