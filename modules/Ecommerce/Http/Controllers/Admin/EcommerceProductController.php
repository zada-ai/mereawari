<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\EcommerceBrand;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceProductService;

/**
 * @group Ecommerce-Admin-Catalog-Products
 *
 * Admin can create/edit a product on behalf of a seller and hide/restore any product.
 */
class EcommerceProductController extends Controller
{
    public function __construct(private readonly EcommerceProductService $products)
    {
    }

    /** Marketplace-wide product list page. */
    public function index(): Response
    {
        return Inertia::render('ecommerce/admin/products/index', [
            'categories' => $this->products->categoryOptions(),
            'statuses' => EcommerceProduct::STATUSES,
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function create(int $storeId): Response
    {
        return Inertia::render('ecommerce/admin/stores/catalog/product-form', $this->formProps(EcommerceStore::findOrFail($storeId), null));
    }

    public function edit(int $storeId, int $id): Response
    {
        $store = EcommerceStore::findOrFail($storeId);
        $product = EcommerceProduct::query()->where('ecommerce_store_id', $storeId)->findOrFail($id);

        return Inertia::render('ecommerce/admin/stores/catalog/product-form', $this->formProps($store, $product));
    }

    public function store(Request $request, int $storeId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = EcommerceStore::findOrFail($storeId);
        $data = $this->products->validate($request->all(), $store);

        return response()->json([
            'successMessage' => 'Product created successfully.',
            'product' => $this->products->present($this->products->save($store, $data)),
        ], 201);
    }

    public function update(Request $request, int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $store = EcommerceStore::findOrFail($storeId);
        $product = EcommerceProduct::query()->where('ecommerce_store_id', $storeId)->findOrFail($id);
        $data = $this->products->validate($request->all(), $store, $product);

        return response()->json([
            'successMessage' => 'Product updated successfully.',
            'product' => $this->products->present($this->products->save($store, $data, $product)),
        ]);
    }

    /** Hide / restore any product. */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:ecommerce_products,id',
            'status' => 'required|string|in:'.implode(',', EcommerceProduct::STATUSES),
        ]);

        EcommerceProduct::findOrFail($validated['id'])->update(['status' => $validated['status']]);

        return response()->json(['successMessage' => 'Product status updated successfully.']);
    }

    public function destroy(int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $this->products->delete(EcommerceProduct::query()->where('ecommerce_store_id', $storeId)->findOrFail($id));

        return response()->json(['successMessage' => 'Product deleted successfully.']);
    }

    public function addImage(Request $request, int $storeId, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $request->validate(['image' => array_merge(['required'], \Modules\Ecommerce\Services\EcommerceUpload::rules(4096)), 'variant_id' => 'nullable|integer', 'color_value' => 'nullable|string|max:60']);
        $product = EcommerceProduct::query()->where('ecommerce_store_id', $storeId)->findOrFail($id);
        $image = $this->products->addImage($product, $request->file('image'), $request->integer('variant_id') ?: null, $request->input('color_value'));

        return response()->json(['successMessage' => 'Image added.', 'image' => ['id' => $image->id, 'url' => $image->url, 'color' => $image->color_value]], 201);
    }

    /** Say which colour a photo shows (empty = every colour). */
    public function updateImage(Request $request, int $storeId, int $id, int $imageId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $request->validate(['color_value' => 'nullable|string|max:60']);
        $product = EcommerceProduct::query()->where('ecommerce_store_id', $storeId)->findOrFail($id);
        $image = $this->products->setImageColor($product, $imageId, $request->input('color_value'));

        return response()->json(['successMessage' => 'Photo updated.', 'image' => ['id' => $image->id, 'url' => $image->url, 'color' => $image->color_value]]);
    }

    public function removeImage(int $storeId, int $id, int $imageId): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $product = EcommerceProduct::query()->where('ecommerce_store_id', $storeId)->findOrFail($id);
        $this->products->removeImage($product, $imageId);

        return response()->json(['successMessage' => 'Image removed.']);
    }

    /** @return array<string, mixed> */
    private function formProps(EcommerceStore $store, ?EcommerceProduct $product): array
    {
        return [
            'store' => $store,
            'product' => $product ? $this->products->present($this->products->load($product)) : null,
            'categories' => $this->products->categoryOptions(),
            'brands' => EcommerceBrand::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'statuses' => EcommerceProduct::STATUSES,
            'limits' => [
                'options' => EcommerceProductService::MAX_OPTIONS,
                'values' => EcommerceProductService::MAX_VALUES_PER_OPTION,
                'variants' => EcommerceProductService::MAX_VARIANTS,
            ],
            'app_for' => env('APP_FOR'),
        ];
    }
}
