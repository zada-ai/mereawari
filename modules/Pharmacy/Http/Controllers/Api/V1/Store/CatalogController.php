<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Models\PharmacyCategory;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Services\StorePortalContext;

/**
 * @group Pharmacy-Store-Api-Catalog
 *
 * Store mobile catalog list and category/product CRUD for the active branch.
 * Mirrors FoodDelivery's MenuController, minus variant groups/addons (Pharmacy
 * products are flat SKUs — see PharmacyProductAttribute for facets instead).
 */
class CatalogController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsPharmacyApiResponse;

    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    public function index(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        $store = $this->portal->resolveCurrentStore();

        $categories = PharmacyCategory::query()
            ->where('pharmacy_store_id', $store->id)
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

        $category = PharmacyCategory::create([
            'pharmacy_store_id' => $storeId,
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
        $category = PharmacyCategory::query()->where('pharmacy_store_id', $storeId)->findOrFail($id);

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

        $category = PharmacyCategory::query()->where('pharmacy_store_id', $this->portal->resolveCurrentStore()->id)->findOrFail($id);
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

        $product = PharmacyProduct::create($validated);

        return response()->json(['success' => true, 'message' => 'Product created successfully.', 'data' => ['product' => $product]], 201);
    }

    public function updateProduct(Request $request, int $id): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreInventory($portal);

        $storeId = $this->portal->resolveCurrentStore()->id;
        $product = PharmacyProduct::query()->where('pharmacy_store_id', $storeId)->findOrFail($id);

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

        $product = PharmacyProduct::query()->where('pharmacy_store_id', $this->portal->resolveCurrentStore()->id)->findOrFail($id);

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
            'id' => 'required|integer|exists:pharmacy_products,id',
            'field' => 'required|string|in:active,is_available',
            'status' => 'required|boolean',
        ]);

        $product = PharmacyProduct::query()->where('pharmacy_store_id', $this->portal->resolveCurrentStore()->id)->findOrFail($validated['id']);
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
            'id' => 'required|integer|exists:pharmacy_products,id',
            'stock_qty' => 'required|integer|min:0',
        ]);

        $product = PharmacyProduct::query()->where('pharmacy_store_id', $this->portal->resolveCurrentStore()->id)->findOrFail($validated['id']);
        $product->update(['stock_qty' => $validated['stock_qty']]);

        return response()->json(['success' => true, 'message' => 'Stock updated successfully.', 'data' => ['product' => $product->fresh()]]);
    }

    private function validateProduct(Request $request, int $storeId, ?int $productId = null): array
    {
        $validated = $request->validate([
            'pharmacy_category_id' => 'required|integer|exists:pharmacy_categories,id',
            'sku' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'unit_of_measure' => 'required|string|in:'.implode(',', \Modules\Pharmacy\Models\PharmacyProduct::UNITS),
            'unit_value' => 'required|numeric|min:0',
            'price' => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'stock_qty' => 'nullable|integer|min:0',
            'generic_name' => 'nullable|string|max:255',
            'manufacturer' => 'nullable|string|max:255',
            'strength' => 'nullable|string|max:255',
            'dosage_form' => 'nullable|string|max:255',
            'pack_size' => 'nullable|string|max:255',
            'requires_prescription' => 'nullable|boolean',
            'is_returnable' => 'nullable|boolean',
            'is_available' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
            'image' => 'nullable|image|max:2048',
            'remove_image' => 'nullable|boolean',
        ]);

        $categoryExists = PharmacyCategory::query()->where('pharmacy_store_id', $storeId)->where('id', $validated['pharmacy_category_id'])->exists();
        if (! $categoryExists) {
            abort(422, 'Category does not belong to this branch.');
        }

        return [
            'pharmacy_category_id' => $validated['pharmacy_category_id'],
            'pharmacy_store_id' => $storeId,
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'unit_of_measure' => $validated['unit_of_measure'],
            'unit_value' => $validated['unit_value'],
            'price' => $validated['price'],
            'discount_price' => $validated['discount_price'] ?? null,
            'stock_qty' => $validated['stock_qty'] ?? 0,
            'generic_name' => $validated['generic_name'] ?? null,
            'manufacturer' => $validated['manufacturer'] ?? null,
            'strength' => $validated['strength'] ?? null,
            'dosage_form' => $validated['dosage_form'] ?? null,
            'pack_size' => $validated['pack_size'] ?? null,
            'requires_prescription' => filter_var($request->input('requires_prescription', false), FILTER_VALIDATE_BOOLEAN),
            'is_returnable' => filter_var($request->input('is_returnable', false), FILTER_VALIDATE_BOOLEAN),
            'is_available' => filter_var($request->input('is_available', true), FILTER_VALIDATE_BOOLEAN),
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/pharmacy/products', $filename, 'local');

        return $filename;
    }

    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/pharmacy/products/'.$filename);
    }
}
