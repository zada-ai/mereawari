<?php

namespace Modules\Pharmacy\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Pharmacy\Models\PharmacyCategory;

/**
 * @group Pharmacy-Store-Catalog-Categories
 *
 * Store portal CRUD for catalog categories on the active branch.
 */
class CatalogCategoryController extends Controller
{
    use ResolvesStorePortal;

    /**
     * Render the create catalog category form page.
     */
    public function create(): Response
    {
        $store = $this->ownedStore();

        return Inertia::render('pharmacy-delivery/store/catalog/category-form', array_merge($this->portalPageProps(), [
            'store' => $store,
        ]));
    }

    /**
     * Render the edit catalog category form page.
     */
    public function edit(int $id): Response
    {
        $store = $this->ownedStore();
        $category = PharmacyCategory::query()
            ->where('pharmacy_store_id', $store->id)
            ->findOrFail($id);

        return Inertia::render('pharmacy-delivery/store/catalog/category-form', array_merge($this->portalPageProps(), [
            'store' => $store,
            'category' => $category,
        ]));
    }

    /**
     * Create a catalog category for the active branch.
     */
    public function store(Request $request): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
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
     * Update a catalog category belonging to the active branch.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $storeId = $this->ownedStore()->id;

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
     * Delete a catalog category belonging to the active branch.
     */
    public function destroy(int $id): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $category = PharmacyCategory::query()
            ->where('pharmacy_store_id', $this->ownedStore()->id)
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
     * Toggle active status for a catalog category on the active branch.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:pharmacy_categories,id',
            'status' => 'required|boolean',
        ]);

        $category = PharmacyCategory::query()
            ->where('pharmacy_store_id', $this->ownedStore()->id)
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
