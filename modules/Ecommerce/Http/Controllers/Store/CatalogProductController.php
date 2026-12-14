<?php

namespace Modules\Ecommerce\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Exceptions\InsufficientStockException;
use Modules\Ecommerce\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Ecommerce\Models\EcommerceBrand;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceInventoryService;
use Modules\Ecommerce\Services\EcommerceProductService;

/**
 * @group Ecommerce-Store-Catalog-Products
 *
 * Seller portal CRUD for products (with options and variants) on the active branch.
 */
class CatalogProductController extends Controller
{
    use ResolvesStorePortal;

    public function __construct(
        private readonly EcommerceProductService $products,
        private readonly EcommerceInventoryService $inventory,
    ) {
    }

    /** Render the create product form. */
    public function create(): Response
    {
        $this->requireInventoryAbort();

        return Inertia::render('ecommerce/store/catalog/product-form', array_merge($this->portalPageProps(), $this->formProps(null)));
    }

    /** Render the edit product form. */
    public function edit(int $id): Response
    {
        $this->requireInventoryAbort();

        $product = $this->findOwned($id);

        return Inertia::render('ecommerce/store/catalog/product-form', array_merge($this->portalPageProps(), $this->formProps($product)));
    }

    /** Create a product with its options and variants. */
    public function store(Request $request): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $store = $this->ownedStore();
        $data = $this->products->validate($request->all(), $store);
        $product = $this->products->save($store, $data);

        return response()->json([
            'successMessage' => 'Product created successfully.',
            'product' => $this->products->present($product),
        ], 201);
    }

    /** Update a product, its options and variants. */
    public function update(Request $request, int $id): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $store = $this->ownedStore();
        $product = $this->findOwned($id);
        $data = $this->products->validate($request->all(), $store, $product);
        $product = $this->products->save($store, $data, $product);

        return response()->json([
            'successMessage' => 'Product updated successfully.',
            'product' => $this->products->present($product),
        ]);
    }

    /** Delete a product (soft) and free its SKUs. */
    public function destroy(int $id): JsonResponse
    {
        if ($response = $this->guard()) {
            return $response;
        }

        $this->products->delete($this->findOwned($id));

        return response()->json(['successMessage' => 'Product deleted successfully.']);
    }

    /** Publish / hide a product without opening the editor. */
    public function updateStatus(Request $request): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $validated = $request->validate([
            'id' => 'required|integer',
            'status' => 'required|string|in:'.implode(',', EcommerceProduct::STATUSES),
        ]);

        $product = $this->findOwned((int) $validated['id']);

        if ($validated['status'] === EcommerceProduct::STATUS_ACTIVE && ! $product->variants()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['status' => 'Enable at least one variant before publishing.']);
        }

        $product->update(['status' => $validated['status']]);

        return response()->json(['successMessage' => 'Product status updated successfully.']);
    }

    /** Add a gallery image (optionally tied to a variant). */
    public function addImage(Request $request, int $id): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $request->validate([
            'image' => 'required|image|max:4096',
            'variant_id' => 'nullable|integer',
            'color_value' => 'nullable|string|max:60',
        ]);

        $image = $this->products->addImage($this->findOwned($id), $request->file('image'), $request->integer('variant_id') ?: null, $request->input('color_value'));

        return response()->json(['successMessage' => 'Image added.', 'image' => ['id' => $image->id, 'url' => $image->url, 'color' => $image->color_value]], 201);
    }

    /** Say which colour a photo shows (empty = every colour). */
    public function updateImage(Request $request, int $id, int $imageId): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $request->validate(['color_value' => 'nullable|string|max:60']);
        $image = $this->products->setImageColor($this->findOwned($id), $imageId, $request->input('color_value'));

        return response()->json(['successMessage' => 'Photo updated.', 'image' => ['id' => $image->id, 'url' => $image->url, 'color' => $image->color_value]]);
    }

    /** Remove a gallery image. */
    public function removeImage(int $id, int $imageId): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $this->products->removeImage($this->findOwned($id), $imageId);

        return response()->json(['successMessage' => 'Image removed.']);
    }

    /** Quick stock edit for one variant. */
    public function updateStock(Request $request, int $variantId): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $validated = $request->validate(['stock_qty' => 'required|integer|min:0|max:10000000']);

        $variant = EcommerceProductVariant::query()
            ->where('ecommerce_store_id', $this->ownedStore()->id)
            ->findOrFail($variantId);

        try {
            $variant = $this->inventory->setStock($variant->id, (int) $validated['stock_qty']);
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages([
                'stock_qty' => "{$e->requested} unit(s) are held by open orders; stock cannot go below that.",
            ]);
        }

        return response()->json([
            'successMessage' => 'Stock updated.',
            'variant' => ['id' => $variant->id, 'stock_qty' => $variant->stock_qty, 'available_qty' => $variant->available_qty],
        ]);
    }

    /** @return array<string, mixed> */
    private function formProps(?EcommerceProduct $product): array
    {
        return [
            'store' => $this->ownedStore(),
            'product' => $product ? $this->products->present($this->products->load($product)) : null,
            'categories' => $this->products->categoryOptions(),
            'brands' => EcommerceBrand::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'statuses' => EcommerceProduct::STATUSES,
            'limits' => [
                'options' => EcommerceProductService::MAX_OPTIONS,
                'values' => EcommerceProductService::MAX_VALUES_PER_OPTION,
                'variants' => EcommerceProductService::MAX_VARIANTS,
            ],
        ];
    }

    private function findOwned(int $id): EcommerceProduct
    {
        return EcommerceProduct::query()
            ->where('ecommerce_store_id', $this->ownedStore()->id)
            ->findOrFail($id);
    }

    private function requireInventoryAbort(): void
    {
        if (! $this->portal()->canManageInventory()) {
            abort(403, 'Catalog management is not available for your role.');
        }
    }

    /** Role gate and demo-mode block for product deletion. */
    private function guard(): ?JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        return null;
    }
}
