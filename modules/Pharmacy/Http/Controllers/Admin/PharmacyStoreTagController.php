<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Models\PharmacyStoreTag;

/**
 * @group Pharmacy-Admin-Store-Tags
 *
 * CRUD for the global store tag taxonomy (e.g. Organic, Bakery) used for customer browsing.
 */
class PharmacyStoreTagController extends Controller
{
    /**
     * Render the store tags list Inertia page.
     */
    public function index(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/store-tags/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the create tag Inertia form page.
     */
    public function create(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/store-tags/create');
    }

    /**
     * Render the edit tag Inertia form page.
     */
    public function edit(int $id): Response
    {
        $tag = PharmacyStoreTag::findOrFail($id);

        return Inertia::render('pharmacy-delivery/admin/store-tags/create', [
            'tag' => $tag,
        ]);
    }

    /**
     * Return a filtered, paginated JSON list of tags for the admin table.
     */
    public function list(Request $request): JsonResponse
    {
        $query = PharmacyStoreTag::query()->orderBy('sort_order')->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('name', 'like', '%'.$search.'%');
        }

        if ($request->filled('status')) {
            $query->where('active', (int) $request->input('status') === 1);
        }

        $perPage = (int) $request->input('limit', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    /**
     * Create a new store tag with an optional image.
     */
    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|max:2048',
        ]);

        $tag = PharmacyStoreTag::create([
            'name' => $validated['name'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => true,
        ]);

        if ($request->hasFile('image')) {
            $tag->image = $this->storeImage($request->file('image'));
            $tag->save();
        }

        return response()->json([
            'successMessage' => 'Store tag created successfully.',
            'tag' => $tag->fresh(),
        ], 201);
    }

    /**
     * Update an existing store tag.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $tag = PharmacyStoreTag::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|max:2048',
            'remove_image' => 'nullable|boolean',
        ]);

        $tag->name = $validated['name'];
        $tag->sort_order = $validated['sort_order'] ?? $tag->sort_order;

        if ($request->boolean('remove_image') && $tag->image) {
            $this->deleteImage($tag->image);
            $tag->image = null;
        }

        if ($request->hasFile('image')) {
            if ($tag->image) {
                $this->deleteImage($tag->image);
            }
            $tag->image = $this->storeImage($request->file('image'));
        }

        $tag->save();

        return response()->json([
            'successMessage' => 'Store tag updated successfully.',
            'tag' => $tag->fresh(),
        ]);
    }

    /**
     * Delete a store tag.
     */
    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $tag = PharmacyStoreTag::findOrFail($id);

        if ($tag->image) {
            $this->deleteImage($tag->image);
        }

        $tag->delete();

        return response()->json([
            'successMessage' => 'Store tag deleted successfully.',
        ]);
    }

    /**
     * Toggle active status for a store tag.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:pharmacy_store_tags,id',
            'status' => 'required|boolean',
        ]);

        PharmacyStoreTag::where('id', $validated['id'])->update(['active' => $validated['status']]);

        return response()->json([
            'successMessage' => 'Store tag status updated successfully.',
        ]);
    }

    /** Persist an uploaded tag image and return its filename. */
    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/pharmacy/store-tags', $filename, 'local');

        return $filename;
    }

    /** Remove a previously stored tag image file. */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/pharmacy/store-tags/'.$filename);
    }
}
