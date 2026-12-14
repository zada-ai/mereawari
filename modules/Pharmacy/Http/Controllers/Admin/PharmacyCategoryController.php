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
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * @group Pharmacy-Admin-Catalog-Categories
 *
 * CRUD for pharmacy store catalog categories in the admin panel.
 */
class PharmacyCategoryController extends Controller
{
    /**
     * Render the create-category form Inertia page.
     */
    public function create(int $storeId): Response
    {
        $store = PharmacyStore::findOrFail($storeId);

        return Inertia::render('pharmacy-delivery/admin/stores/catalog/category-form', [
            'store' => $store,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the edit-category form Inertia page.
     */
    public function edit(int $storeId, int $id): Response
    {
        $store = PharmacyStore::findOrFail($storeId);
        $category = PharmacyCategory::query()
            ->where('pharmacy_store_id', $storeId)
            ->findOrFail($id);

        return Inertia::render('pharmacy-delivery/admin/stores/catalog/category-form', [
            'store' => $store,
            'category' => $category,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Create a new catalog category for a store.
     */
    public function store(Request $request, int $storeId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        PharmacyStore::findOrFail($storeId);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
            'image' => 'nullable|image|max:2048',
        ]);

        $category = PharmacyCategory::create([
            'pharmacy_store_id' => $storeId,
            'name' => $validated['name'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
            'image' => $request->hasFile('image') ? $this->storeImage($request->file('image')) : null,
        ]);

        return response()->json([
            'successMessage' => 'Category created successfully.',
            'category' => $category,
        ], 201);
    }

    /**
     * Update an existing catalog category.
     */
    public function update(Request $request, int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $category = PharmacyCategory::query()
            ->where('pharmacy_store_id', $storeId)
            ->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
            'image' => 'nullable|image|max:2048',
            'remove_image' => 'nullable|boolean',
        ]);

        $update = [
            'name' => $validated['name'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
        ];

        if ($request->boolean('remove_image') && $category->image) {
            $this->deleteImage($category->image);
            $update['image'] = null;
        }

        if ($request->hasFile('image')) {
            if ($category->image) {
                $this->deleteImage($category->image);
            }
            $update['image'] = $this->storeImage($request->file('image'));
        }

        $category->update($update);

        return response()->json([
            'successMessage' => 'Category updated successfully.',
            'category' => $category->fresh(),
        ]);
    }

    /**
     * Delete a catalog category.
     */
    public function destroy(int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $category = PharmacyCategory::query()
            ->where('pharmacy_store_id', $storeId)
            ->findOrFail($id);

        if ($category->image) {
            $this->deleteImage($category->image);
        }

        $category->delete();

        return response()->json([
            'successMessage' => 'Category deleted successfully.',
        ]);
    }

    /**
     * Toggle catalog category active status.
     */
    public function updateStatus(Request $request, int $storeId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:pharmacy_categories,id',
            'status' => 'required|boolean',
        ]);

        $category = PharmacyCategory::query()
            ->where('pharmacy_store_id', $storeId)
            ->findOrFail($validated['id']);

        $category->update(['active' => $validated['status']]);

        return response()->json([
            'successMessage' => 'Category status updated successfully.',
        ]);
    }

    /** Persist a category image upload and return its filename. */
    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/pharmacy/categories', $filename, 'local');

        return $filename;
    }

    /** Remove a previously stored category image file. */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/pharmacy/categories/'.$filename);
    }
}
