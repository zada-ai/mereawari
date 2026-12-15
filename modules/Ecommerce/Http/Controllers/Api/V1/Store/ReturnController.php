<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Enums\EcommerceReturnStatus as Status;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Services\EcommerceReturnPresenter;
use Modules\Ecommerce\Services\EcommerceReturnService;
use Modules\Ecommerce\Services\StorePortalContext;

/**
 * @group Ecommerce-Store-Api-Returns
 *
 * The seller's returns inbox: answer a change-of-mind request, see goods on their way back, and inspect a parcel that
 * arrived (accept it, or report a problem for support).
 */
class ReturnController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsEcommerceApiResponse;

    /** Tab => statuses. */
    private const TABS = [
        'action' => [Status::Requested, Status::Received],
        'in_transit' => [Status::Approved, Status::PickupScheduled, Status::PickedUp],
        'history' => [Status::Refunded, Status::Rejected, Status::Disputed, Status::AdminRejected, Status::Cancelled, Status::Lapsed],
    ];

    public function __construct(
        private readonly EcommerceReturnService $returns,
        private readonly EcommerceReturnPresenter $presenter,
        private readonly StorePortalContext $portal,
    ) {
    }

    /** @queryParam tab string action|in_transit|history. Example: action */
    public function index(Request $request): JsonResponse
    {
        $store = $this->store();
        $tab = $request->query('tab', 'action');
        abort_unless(isset(self::TABS[$tab]), 422, 'Unknown tab.');

        $page = EcommerceReturnRequest::query()->where('ecommerce_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, self::TABS[$tab]))
            ->with(['items.orderItem', 'subOrder', 'order'])->orderByDesc('id')->paginate(20);

        $counts = [];
        foreach (self::TABS as $name => $statuses) {
            $counts[$name] = EcommerceReturnRequest::query()->where('ecommerce_store_id', $store->id)->whereIn('status', array_map(fn ($s) => $s->value, $statuses))->count();
        }

        return $this->success($page->getCollection()->map(fn ($r) => $this->presenter->seller($r))->all(), ['counts' => $counts] + $this->paginationMeta($page));
    }

    public function show(int $id): JsonResponse
    {
        $return = EcommerceReturnRequest::query()->where('ecommerce_store_id', $this->store()->id)->with(['items.orderItem', 'subOrder', 'order'])->find($id);
        abort_unless($return, 404, 'Return not found.');

        return $this->success($this->presenter->seller($return));
    }

    public function approve(int $id): JsonResponse
    {
        return $this->act(fn ($storeId) => $this->returns->sellerApprove($id, $storeId));
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return $this->act(fn ($storeId) => $this->returns->sellerReject($id, $storeId, $v['reason']));
    }

    /** @bodyParam resellable boolean required Whether the goods can go back on sale. */
    public function accept(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['resellable' => ['required', 'boolean']]);

        return $this->act(fn ($storeId) => $this->returns->sellerAccept($id, $storeId, (bool) $v['resellable']));
    }

    public function problem(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']]);

        return $this->act(fn ($storeId) => $this->returns->sellerReportProblem($id, $storeId, $v['note']));
    }

    private function act(callable $action): JsonResponse
    {
        $store = $this->store(write: true);

        try {
            $return = $action($store->id);
        } catch (EcommerceOrderException $e) {
            return response()->json(['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()], $e->httpStatus);
        }

        return $this->success($this->presenter->seller($return->load(['items.orderItem', 'subOrder', 'order'])));
    }

    private function store(bool $write = false)
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);
        if ($write) {
            $this->denyIfDemo();
        }

        return $this->portal->resolveCurrentStore();
    }
}
