<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceProductService;

/**
 * @group Ecommerce-Admin-Store-Catalog
 *
 * Admin view of one seller's catalog.
 */
class StoreCatalogController extends Controller
{
    public function __construct(private readonly EcommerceProductService $products)
    {
    }

    public function index(int $storeId): Response
    {
        $store = EcommerceStore::with('user')->findOrFail($storeId);

        return Inertia::render('ecommerce/admin/stores/catalog/index', [
            'store' => $store,
            'categories' => $this->products->categoryOptions(),
            'statuses' => EcommerceProduct::STATUSES,
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function list(Request $request, int $storeId): JsonResponse
    {
        EcommerceStore::findOrFail($storeId);

        return $this->productPage($this->products->paginate($storeId, $request->only(['q', 'category_id', 'status']), (int) $request->integer('per_page', 20)));
    }

    /** Every seller's products, for marketplace-wide moderation. */
    public function all(Request $request): JsonResponse
    {
        return $this->productPage($this->products->paginate(null, $request->only(['q', 'category_id', 'status']), (int) $request->integer('per_page', 20)));
    }

    private function productPage($page): JsonResponse
    {
        return response()->json([
            'products' => collect($page->items())->map(fn ($p) => $this->products->summary($p) + ['store' => $p->store?->name])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
