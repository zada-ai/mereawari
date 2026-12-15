<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Enums\FoodOrderChannel;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodStorePayout;
use Modules\FoodDelivery\Services\FoodOrderService;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Store-Api-Reports
 *
 * Store mobile sales reports, payout history, and earnings breakdown.
 */
class ReportsController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * ReportsController constructor.
     *
     * @param FoodOrderService $orders
     * @param StorePortalContext $portal
     */
    public function __construct(
        private readonly FoodOrderService $orders,
        private readonly StorePortalContext $portal
    ) {
    }

    /**
     * Return report stats, top items, and payout summary for a date range.
     *
     * @queryParam period string optional Preset period (today, 7d, 30d, custom).
     * @queryParam date_from string optional Custom range start (YYYY-MM-DD).
     * @queryParam date_to string optional Custom range end (YYYY-MM-DD).
     */
    public function stats(Request $request): JsonResponse
    {
        $this->authorizeReports();

        $store = $this->portal->resolveCurrentStore();
        $range = $this->orders->resolveReportRange(
            $request->string('period')->toString() ?: 'today',
            $request->string('date_from')->toString() ?: null,
            $request->string('date_to')->toString() ?: null,
        );

        return $this->success([
            'stats' => $this->orders->reportStats($store, $range['from'], $range['to']),
            'top_items' => $this->orders->topSellingItems($store, $range['from'], $range['to']),
            'payout' => $this->orders->payoutSummary($store),
            'range' => $range,
        ]);
    }

    /**
     * Paginated payout history for the active branch (portal parity).
     *
     * @queryParam limit integer optional Page size (1–50, default 10).
     */
    public function payoutHistory(Request $request): JsonResponse
    {
        $this->authorizeReports();

        $store = $this->portal->resolveCurrentStore();
        $paginator = FoodStorePayout::query()
            ->where('food_store_id', $store->id)
            ->latest()
            ->paginate(min(max((int) $request->input('limit', 10), 1), 50));

        return $this->success([
            'results' => $paginator->items(),
        ], $this->paginationMeta($paginator));
    }

    /**
     * Recent settled online orders for earnings breakdown (portal parity).
     */
    public function earningsBreakdown(): JsonResponse
    {
        $this->authorizeReports();

        $store = $this->portal->resolveCurrentStore();
        $completed = [FoodOrderStatus::Delivered->value, FoodOrderStatus::Rated->value];

        $orders = FoodOrder::query()
            ->where('food_store_id', $store->id)
            ->whereIn('status', $completed)
            ->where('order_channel', '!=', FoodOrderChannel::Pos)
            ->whereNotNull('settlement_finalized_at')
            ->latest()
            ->limit(50)
            ->get([
                'id', 'order_no', 'created_at', 'payment_opt', 'store_price',
                'admin_commission_amount', 'promo_discount_amount', 'offer_discount_amount',
                'store_net_amount', 'is_payout',
            ]);

        return $this->success([
            'orders' => $orders,
        ]);
    }

    private function authorizeReports(): void
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreReports($portal);
    }
}
