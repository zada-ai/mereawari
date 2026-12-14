<?php

namespace Modules\Ecommerce\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Services\EcommerceProductService;

/**
 * @group Ecommerce-Store-Catalog
 *
 * Seller portal catalog overview: the active branch's products.
 */
class CatalogController extends Controller
{
    use ResolvesStorePortal;

    public function __construct(private readonly EcommerceProductService $products)
    {
    }

    /** Render the seller catalog index page. */
    public function index(): Response
    {
        if (! $this->portal()->canManageInventory()) {
            abort(403, 'Catalog management is not available for your role.');
        }

        return Inertia::render('ecommerce/store/catalog/index', array_merge($this->portalPageProps(), [
            'store' => $this->ownedStore(),
            'categories' => $this->products->categoryOptions(),
            'statuses' => EcommerceProduct::STATUSES,
        ]));
    }

    /** Paginated product list for the active branch. */
    public function list(Request $request): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $page = $this->products->paginate(
            $this->ownedStore()->id,
            $request->only(['q', 'category_id', 'status']),
            (int) $request->integer('per_page', 20)
        );

        return response()->json([
            'products' => collect($page->items())->map(fn ($p) => $this->products->summary($p))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}
