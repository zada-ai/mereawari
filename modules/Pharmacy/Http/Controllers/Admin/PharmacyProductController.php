<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Models\PharmacyCategory;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * @group Pharmacy-Admin-Catalog-Products
 *
 * CRUD for pharmacy store catalog products in the admin panel.
 */
class PharmacyProductController extends Controller
{
    /**
     * Render the create-product form Inertia page.
     */
    public function create(Request $request, int $storeId): Response
    {
        $store = PharmacyStore::findOrFail($storeId);
        $categories = PharmacyCategory::query()
            ->where('pharmacy_store_id', $storeId)
            ->where('active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        return Inertia::render('pharmacy-delivery/admin/stores/catalog/product-form', [
            'store' => $store,
            'categories' => $categories,
            'selectedCategoryId' => $request->integer('category_id') ?: null,
            'units' => PharmacyProduct::UNITS,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the edit-product form Inertia page.
     */
    public function edit(int $storeId, int $id): Response
    {
        $store = PharmacyStore::findOrFail($storeId);
        $product = PharmacyProduct::query()
            ->where('pharmacy_store_id', $storeId)
            ->findOrFail($id);

        $categories = PharmacyCategory::query()
            ->where('pharmacy_store_id', $storeId)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        return Inertia::render('pharmacy-delivery/admin/stores/catalog/product-form', [
            'store' => $store,
            'product' => $product,
            'categories' => $categories,
            'selectedCategoryId' => $product->pharmacy_category_id,
            'units' => PharmacyProduct::UNITS,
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

        PharmacyStore::findOrFail($storeId);

        $validated = $this->validateProduct($request, $storeId);

        if ($request->hasFile('image')) {
            $validated['image'] = $this->storeImage($request->file('image'));
        }

        $product = PharmacyProduct::create($validated);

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

        $product = PharmacyProduct::query()
            ->where('pharmacy_store_id', $storeId)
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

        $product = PharmacyProduct::query()
            ->where('pharmacy_store_id', $storeId)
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
            'id' => 'required|integer|exists:pharmacy_products,id',
            'field' => 'required|string|in:active,is_available',
            'status' => 'required|boolean',
        ]);

        $product = PharmacyProduct::query()
            ->where('pharmacy_store_id', $storeId)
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
            'pharmacy_category_id' => 'required|integer|exists:pharmacy_categories,id',
            'sku' => 'required|string|max:100|unique:pharmacy_products,sku,'.($productId ?? 'NULL').',id,pharmacy_store_id,'.$storeId,
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'unit_of_measure' => 'required|string|in:'.implode(',', PharmacyProduct::UNITS),
            'unit_value' => 'required|numeric|min:0.01',
            'price' => 'required|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0|lt:price',
            'stock_qty' => 'required|integer|min:0',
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

        $categoryExists = PharmacyCategory::query()
            ->where('pharmacy_store_id', $storeId)
            ->where('id', $validated['pharmacy_category_id'])
            ->exists();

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
            'stock_qty' => $validated['stock_qty'],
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

    /** Persist a product image upload and return its filename. */
    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/pharmacy/products', $filename, 'local');

        return $filename;
    }

    /** Remove a previously stored product image file. */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/pharmacy/products/'.$filename);
    }
}
