<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceOrderPresenter;
use Modules\Ecommerce\Services\EcommerceOrderService;
use Modules\Ecommerce\Services\StorePortalContext;

/**
 * @group Ecommerce-Store-Api-Orders
 *
 * The seller's share of customer orders (one sub-order each): list by tab, detail, confirm, reject, pack.
 */
class OrderController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsEcommerceApiResponse;

    /** Tab => statuses. */
    private const TABS = [
        'new' => ['placed'],
        'to_pack' => ['seller_confirmed'],
        'packed' => EcommerceOrderService::WITH_COURIER,
        'history' => EcommerceOrderService::SELLER_HISTORY,
    ];

    public function __construct(
        private readonly EcommerceOrderService $orders,
        private readonly EcommerceOrderPresenter $presenter,
        private readonly StorePortalContext $portal,
    ) {
    }

    /** @queryParam tab string new|to_pack|packed|history. Example: new */
    public function index(Request $request): JsonResponse
    {
        $store = $this->store();
        $tab = $request->query('tab', 'new');
        abort_unless(isset(self::TABS[$tab]), 422, 'Unknown tab.');

        $page = EcommerceSubOrder::query()
            ->where('ecommerce_store_id', $store->id)
            ->whereIn('status', self::TABS[$tab])
            ->with(['order', 'items'])
            ->orderByRaw('seller_confirm_by is null, seller_confirm_by asc')
            ->orderByDesc('id')
            ->paginate(20);

        return $this->success(
            $page->getCollection()->map(fn ($s) => $this->presenter->sellerSubOrder($s))->all(),
            ['counts' => $this->orders->counts($store->id)] + $this->paginationMeta($page)
        );
    }

    public function show(int $id): JsonResponse
    {
        $sub = EcommerceSubOrder::query()->where('ecommerce_store_id', $this->store()->id)
            ->where('status', '!=', 'pending_payment')->with(['order', 'items'])->find($id);
        abort_unless($sub, 404, 'Order not found.');

        return $this->success($this->presenter->sellerSubOrder($sub));
    }

    public function confirm(int $id): JsonResponse
    {
        return $this->act(fn ($storeId) => $this->orders->confirm($id, $storeId));
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return $this->act(fn ($storeId) => $this->orders->reject($id, $storeId, $validated['reason']));
    }

    public function pack(int $id): JsonResponse
    {
        return $this->act(fn ($storeId) => $this->orders->pack($id, $storeId));
    }

    private function act(callable $action): JsonResponse
    {
        $store = $this->store();

        try {
            $sub = $action($store->id);
        } catch (EcommerceOrderException $e) {
            return response()->json(['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }

        return $this->success($this->presenter->sellerSubOrder($sub));
    }

    private function store()
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);

        return $this->portal->resolveCurrentStore();
    }
}
