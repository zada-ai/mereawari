<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Exceptions\InsufficientStockException;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Models\EcommerceBrand;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceCatalogStatsService;
use Modules\Ecommerce\Services\EcommerceInventoryService;
use Modules\Ecommerce\Services\EcommerceProductService;
use Modules\Ecommerce\Services\StorePortalContext;

/**
 * @group Ecommerce-Store-Api-Catalog
 *
 * Seller mobile catalog: products with options and variants for the active branch.
 */
class CatalogController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsEcommerceApiResponse;

    public function __construct(
        private readonly StorePortalContext $portal,
        private readonly EcommerceProductService $products,
        private readonly EcommerceInventoryService $inventory,
    ) {
    }

    /** Categories, brands and limits the product editor needs. */
    public function meta(): JsonResponse
    {
        $this->authorizeInventory();

        return $this->success([
            'categories' => $this->products->categoryOptions(),
            'brands' => EcommerceBrand::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'statuses' => EcommerceProduct::STATUSES,
            'limits' => [
                'options' => EcommerceProductService::MAX_OPTIONS,
                'values' => EcommerceProductService::MAX_VALUES_PER_OPTION,
                'variants' => EcommerceProductService::MAX_VARIANTS,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeInventory();

        $page = $this->products->paginate(
            $this->portal->resolveCurrentStore()->id,
            $request->only(['q', 'category_id', 'status']),
            (int) $request->integer('per_page', 20)
        );

        return $this->success(
            collect($page->items())->map(fn ($p) => $this->products->summary($p))->values(),
            $this->paginationMeta($page)
        );
    }

    /**
     * Flat variant list for the quick stock editor.
     *
     * @queryParam q string Search product name or SKU.
     * @queryParam filter string all|low|out (low = at or below the threshold but not out).
     */
    public function variants(Request $request): JsonResponse
    {
        $this->authorizeInventory();

        $store = $this->portal->resolveCurrentStore();
        $threshold = EcommerceCatalogStatsService::lowStockThreshold();
        $filter = in_array($request->query('filter'), ['low', 'out'], true) ? $request->query('filter') : 'all';
        $q = trim((string) $request->query('q', ''));

        $query = EcommerceProductVariant::query()
            ->with(['product:id,name,image,status,ecommerce_store_id', 'optionValues'])
            ->where('ecommerce_store_id', $store->id)
            ->whereHas('product')
            ->when($q !== '', function ($w) use ($q) {
                $w->where(function ($x) use ($q) {
                    $x->where('sku', 'like', "%{$q}%")
                        ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$q}%"));
                });
            });

        if ($filter === 'out') {
            $query->where('is_active', true)->whereRaw('stock_qty - reserved_qty <= 0');
        } elseif ($filter === 'low') {
            $query->where('is_active', true)->whereRaw('stock_qty - reserved_qty > 0 AND stock_qty - reserved_qty <= ?', [$threshold]);
        }

        $page = $filter === 'all'
            ? $query->orderBy('ecommerce_product_id')->orderBy('sort_order')->orderBy('id')
            : $query->orderByRaw('stock_qty - reserved_qty asc')->orderBy('id');

        $page = $page->paginate(max(1, min(100, (int) $request->integer('per_page', 30))));

        $rows = collect($page->items())->map(fn (EcommerceProductVariant $v) => [
            'id' => $v->id,
            'product_id' => $v->ecommerce_product_id,
            'product_name' => $v->product?->name,
            'product_status' => $v->product?->status,
            'image_url' => $v->product?->image_url,
            'sku' => $v->sku,
            'label' => $v->optionLabel(),
            'price' => $v->price,
            'stock_qty' => $v->stock_qty,
            'reserved_qty' => $v->reserved_qty,
            'available_qty' => $v->available_qty,
            'is_active' => $v->is_active,
        ])->values();

        return $this->success($rows, $this->paginationMeta($page) + ['low_stock_threshold' => $threshold]);
    }

    public function show(int $id): JsonResponse
    {
        $this->authorizeInventory();

        return $this->success($this->products->present($this->findOwned($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeInventory();

        $store = $this->portal->resolveCurrentStore();
        $data = $this->products->validate($request->all(), $store);

        return $this->success($this->products->present($this->products->save($store, $data)), [], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->authorizeInventory();

        $store = $this->portal->resolveCurrentStore();
        $product = $this->findOwned($id);
        $data = $this->products->validate($request->all(), $store, $product);

        return $this->success($this->products->present($this->products->save($store, $data, $product)));
    }

    /** Publish or hide without resending the whole product. */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $this->authorizeInventory();

        $validated = $request->validate(['status' => 'required|string|in:'.implode(',', EcommerceProduct::STATUSES)]);
        $product = $this->findOwned($id);

        if ($validated['status'] === EcommerceProduct::STATUS_ACTIVE && ! $product->variants()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['status' => 'Enable at least one variant before publishing.']);
        }

        $product->update(['status' => $validated['status']]);

        return $this->success(['id' => $product->id, 'status' => $product->status]);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->authorizeInventory();
        $this->denyIfDemo();

        $this->products->delete($this->findOwned($id));

        return $this->success(['deleted' => true]);
    }

    public function addImage(Request $request, int $id): JsonResponse
    {
        $this->authorizeInventory();

        $request->validate(['image' => array_merge(['required'], \Modules\Ecommerce\Services\EcommerceUpload::rules(4096)), 'variant_id' => 'nullable|integer', 'color_value' => 'nullable|string|max:60']);
        $image = $this->products->addImage($this->findOwned($id), $request->file('image'), $request->integer('variant_id') ?: null, $request->input('color_value'));

        return $this->success(['id' => $image->id, 'url' => $image->url, 'color' => $image->color_value], [], 201);
    }

    /** Say which colour a photo shows (null or empty = every colour). */
    public function updateImage(Request $request, int $id, int $imageId): JsonResponse
    {
        $this->authorizeInventory();

        $request->validate(['color_value' => 'nullable|string|max:60']);
        $image = $this->products->setImageColor($this->findOwned($id), $imageId, $request->input('color_value'));

        return $this->success(['id' => $image->id, 'url' => $image->url, 'color' => $image->color_value]);
    }

    public function removeImage(int $id, int $imageId): JsonResponse
    {
        $this->authorizeInventory();

        $this->products->removeImage($this->findOwned($id), $imageId);

        return $this->success(['deleted' => true]);
    }

    public function updateStock(Request $request, int $variantId): JsonResponse
    {
        $this->authorizeInventory();

        $validated = $request->validate(['stock_qty' => 'required|integer|min:0|max:10000000']);

        $variant = EcommerceProductVariant::query()
            ->where('ecommerce_store_id', $this->portal->resolveCurrentStore()->id)
            ->findOrFail($variantId);

        try {
            $variant = $this->inventory->setStock($variant->id, (int) $validated['stock_qty']);
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages([
                'stock_qty' => "{$e->requested} unit(s) are held by open orders; stock cannot go below that.",
            ]);
        }

        return $this->success(['id' => $variant->id, 'stock_qty' => $variant->stock_qty, 'available_qty' => $variant->available_qty]);
    }

    private function authorizeInventory(): void
    {
        $this->authorizeStoreInventory($this->authorizeStorePortal());
    }

    private function findOwned(int $id): EcommerceProduct
    {
        return EcommerceProduct::query()
            ->where('ecommerce_store_id', $this->portal->resolveCurrentStore()->id)
            ->findOrFail($id);
    }
}
