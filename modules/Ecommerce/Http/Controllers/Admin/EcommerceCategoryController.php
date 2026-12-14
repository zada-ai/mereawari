<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\EcommerceCategory;

/**
 * @group Ecommerce-Admin-Categories
 *
 * Marketplace-wide category tree. Commission and return rules set here apply to every seller's
 * products in the category (and its sub-categories unless they override).
 */
class EcommerceCategoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('ecommerce/admin/categories/index', ['app_for' => env('APP_FOR')]);
    }

    /** Flat list with parent name and product counts. */
    public function list(): JsonResponse
    {
        $categories = EcommerceCategory::query()
            ->with('parent:id,name')
            ->withCount('products')
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        return response()->json(['categories' => $categories]);
    }

    public function create(): Response
    {
        return Inertia::render('ecommerce/admin/categories/form', [
            'parents' => $this->parentOptions(null),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function edit(int $id): Response
    {
        $category = EcommerceCategory::findOrFail($id);

        return Inertia::render('ecommerce/admin/categories/form', [
            'category' => $category,
            'parents' => $this->parentOptions($category),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $data = $this->validated($request, null);
        if ($request->hasFile('image')) {
            $data['image'] = $this->storeImage($request->file('image'));
        }

        return response()->json([
            'successMessage' => 'Category created successfully.',
            'category' => EcommerceCategory::create($data),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $category = EcommerceCategory::findOrFail($id);
        $data = $this->validated($request, $category);

        if ($request->boolean('remove_image') && $category->image) {
            Storage::disk('local')->delete('uploads/ecommerce/categories/'.$category->image);
            $data['image'] = null;
        }
        if ($request->hasFile('image')) {
            if ($category->image) {
                Storage::disk('local')->delete('uploads/ecommerce/categories/'.$category->image);
            }
            $data['image'] = $this->storeImage($request->file('image'));
        }

        $category->update($data);

        return response()->json(['successMessage' => 'Category updated successfully.', 'category' => $category->fresh()]);
    }

    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate(['id' => 'required|integer|exists:ecommerce_categories,id', 'status' => 'required|boolean']);
        EcommerceCategory::findOrFail($validated['id'])->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Category status updated successfully.']);
    }

    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $category = EcommerceCategory::findOrFail($id);

        if ($category->products()->exists()) {
            return response()->json(['alertMessage' => 'This category still has products. Move or delete them first.'], 422);
        }
        if ($category->children()->exists()) {
            return response()->json(['alertMessage' => 'Delete or move the sub-categories first.'], 422);
        }

        if ($category->image) {
            Storage::disk('local')->delete('uploads/ecommerce/categories/'.$category->image);
        }
        $category->delete();

        return response()->json(['successMessage' => 'Category deleted successfully.']);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?EcommerceCategory $category): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|integer|exists:ecommerce_categories,id',
            'sort_order' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
            'commission_percent' => 'nullable|numeric|min:0|max:100',
            'return_window_days' => 'nullable|integer|min:0|max:365',
            'is_returnable' => 'nullable|boolean',
            'image' => 'nullable|image|max:2048',
        ]);

        $parentId = $validated['parent_id'] ?? null;
        if ($parentId && $category && $this->isSelfOrDescendant($category, (int) $parentId)) {
            throw ValidationException::withMessages(['parent_id' => 'A category cannot sit under itself or its own sub-category.']);
        }

        return [
            'name' => $validated['name'],
            'parent_id' => $parentId,
            'sort_order' => $validated['sort_order'] ?? 0,
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
            'commission_percent' => ($validated['commission_percent'] ?? '') === '' ? null : $validated['commission_percent'],
            'return_window_days' => ($validated['return_window_days'] ?? '') === '' ? null : $validated['return_window_days'],
            'is_returnable' => filter_var($request->input('is_returnable', true), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    private function isSelfOrDescendant(EcommerceCategory $category, int $candidateParentId): bool
    {
        $id = $candidateParentId;
        $guard = 0;
        while ($id && $guard++ < 20) {
            if ($id === $category->id) {
                return true;
            }
            $id = (int) EcommerceCategory::query()->whereKey($id)->value('parent_id');
        }

        return false;
    }

    /** Parent choices: everything except the category itself and its descendants. */
    private function parentOptions(?EcommerceCategory $category): array
    {
        return EcommerceCategory::query()
            ->orderBy('name')
            ->get(['id', 'parent_id', 'name'])
            ->reject(fn ($c) => $category && $this->isSelfOrDescendant($category, $c->id))
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])
            ->values()
            ->all();
    }

    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/ecommerce/categories', $filename, 'local');

        return $filename;
    }
}
