<?php

namespace Modules\Grocery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Models\GroceryCategory;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Models\GroceryStore;

/**
 * @group Grocery-Admin-Catalog-Products
 *
 * CRUD for grocery store catalog products in the admin panel.
 */
class GroceryProductController extends Controller
{
    /**
     * Render the create-product form Inertia page.
     */
    public function create(Request $request, int $storeId): Response
    {
        $store = GroceryStore::findOrFail($storeId);
        $categories = GroceryCategory::query()
            ->where('grocery_store_id', $storeId)
            ->where('active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        return Inertia::render('grocery-delivery/admin/stores/catalog/product-form', [
            'store' => $store,
            'categories' => $categories,
            'selectedCategoryId' => $request->integer('category_id') ?: null,
            'units' => GroceryProduct::UNITS,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the edit-product form Inertia page.
     */
    public function edit(int $storeId, int $id): Response
    {
        $store = GroceryStore::findOrFail($storeId);
        $product = GroceryProduct::query()
            ->where('grocery_store_id', $storeId)
            ->findOrFail($id);

        $categories = GroceryCategory::query()
            ->where('grocery_store_id', $storeId)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        return Inertia::render('grocery-delivery/admin/stores/catalog/product-form', [
            'store' => $store,
            'product' => $product,
            'categories' => $categories,
            'selectedCategoryId' => $product->grocery_category_id,
            'units' => GroceryProduct::UNITS,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Create a new catalog product for a store.
     */
    public function store(Request $request, int $storeId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        GroceryStore::findOrFail($storeId);

        $validated = $this->validateProduct($request, $storeId);

        if ($request->hasFile('image')) {
            $validated['image'] = $this->storeImage($request->file('image'));
        }

        $product = GroceryProduct::create($validated);

        return response()->json([
            'successMessage' => 'Product created successfully.',
            'product' => $product,
        ], 201);
    }

    /**
     * Update an existing catalog product.
     */
    public function update(Request $request, int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $product = GroceryProduct::query()
            ->where('grocery_store_id', $storeId)
            ->findOrFail($id);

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

        return response()->json([
            'successMessage' => 'Product updated successfully.',
            'product' => $product->fresh(),
        ]);
    }

    /**
     * Delete a catalog product and its image.
     */
    public function destroy(int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $product = GroceryProduct::query()
            ->where('grocery_store_id', $storeId)
            ->findOrFail($id);

        if ($product->image) {
            $this->deleteImage($product->image);
        }

        $product->delete();

        return response()->json([
            'successMessage' => 'Product deleted successfully.',
        ]);
    }

    /**
     * Toggle product active or availability status.
     */
    public function updateStatus(Request $request, int $storeId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:grocery_products,id',
            'field' => 'required|string|in:active,is_available',
            'status' => 'required|boolean',
        ]);

        $product = GroceryProduct::query()
            ->where('grocery_store_id', $storeId)
            ->findOrFail($validated['id']);

        $product->update([$validated['field'] => $validated['status']]);

        return response()->json([
            'successMessage' => 'Product status updated successfully.',
        ]);
    }

    /** Validate and normalize product create/update payload for a store. */
    private function validateProduct(Request $request, int $storeId, ?int $productId = null): array
    {
        $validated = $request->validate([
            'grocery_category_id' => 'required|integer|exists:grocery_categories,id',
            'sku' => 'nullable|string|max:100|unique:grocery_products,sku,'.($productId ?? 'NULL').',id,grocery_store_id,'.$storeId,
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'unit_of_measure' => 'required|string|in:'.implode(',', GroceryProduct::UNITS),
            'unit_value' => 'required|numeric|min:0.01',
            'price' => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0|lt:price',
            'stock_qty' => 'required|integer|min:0',
            'is_returnable' => 'nullable|boolean',
            'is_available' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
            'image' => 'nullable|image|max:2048',
            'remove_image' => 'nullable|boolean',
        ]);

        if (empty($validated['sku'])) {
            $validated['sku'] = 'GRC-' . strtoupper(Str::random(8));
        }

        $categoryExists = GroceryCategory::query()
            ->where('grocery_store_id', $storeId)
            ->where('id', $validated['grocery_category_id'])
            ->exists();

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
            'stock_qty' => $validated['stock_qty'],
            'is_returnable' => filter_var($request->input('is_returnable', false), FILTER_VALIDATE_BOOLEAN),
            'is_available' => filter_var($request->input('is_available', true), FILTER_VALIDATE_BOOLEAN),
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /** Persist a product image upload and return its filename. */
    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/grocery/products', $filename, 'local');

        return $filename;
    }

    /** Remove a previously stored product image file. */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/grocery/products/'.$filename);
    }
}
