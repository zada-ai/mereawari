<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\EcommerceBrand;

/**
 * @group Ecommerce-Admin-Brands
 */
class EcommerceBrandController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('ecommerce/admin/brands/index', ['app_for' => env('APP_FOR')]);
    }

    public function list(): JsonResponse
    {
        return response()->json([
            'brands' => EcommerceBrand::query()->withCount('products')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:ecommerce_brands,name,NULL,id,deleted_at,NULL',
            'active' => 'nullable|boolean',
            'logo' => 'nullable|image|max:2048',
        ]);

        $brand = EcommerceBrand::create([
            'name' => $validated['name'],
            'active' => filter_var($request->input('active', true), FILTER_VALIDATE_BOOLEAN),
            'logo' => $request->hasFile('logo') ? $this->storeLogo($request->file('logo')) : null,
        ]);

        return response()->json(['successMessage' => 'Brand created successfully.', 'brand' => $brand], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $brand = EcommerceBrand::findOrFail($id);
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:ecommerce_brands,name,'.$brand->id.',id,deleted_at,NULL',
            'active' => 'nullable|boolean',
            'logo' => 'nullable|image|max:2048',
        ]);

        $data = [
            'name' => $validated['name'],
            'active' => filter_var($request->input('active', $brand->active), FILTER_VALIDATE_BOOLEAN),
        ];
        if ($request->hasFile('logo')) {
            if ($brand->logo) {
                Storage::disk('local')->delete('uploads/ecommerce/brands/'.$brand->logo);
            }
            $data['logo'] = $this->storeLogo($request->file('logo'));
        }
        $brand->update($data);

        return response()->json(['successMessage' => 'Brand updated successfully.', 'brand' => $brand->fresh()]);
    }

    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate(['id' => 'required|integer|exists:ecommerce_brands,id', 'status' => 'required|boolean']);
        EcommerceBrand::findOrFail($validated['id'])->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Brand status updated successfully.']);
    }

    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $brand = EcommerceBrand::findOrFail($id);
        // Products keep selling; the FK nulls the brand reference.
        if ($brand->logo) {
            Storage::disk('local')->delete('uploads/ecommerce/brands/'.$brand->logo);
        }
        $brand->delete();

        return response()->json(['successMessage' => 'Brand deleted successfully.']);
    }

    private function storeLogo($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/ecommerce/brands', $filename, 'local');

        return $filename;
    }
}
