<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Enums\PharmacyOrderChannel;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyStorePayout;
use Modules\Pharmacy\Services\PharmacyOrderService;
use Modules\Pharmacy\Services\StorePortalContext;

/**
 * @group Pharmacy-Store-Api-Reports
 *
 * Store mobile sales reports, payout history, and earnings breakdown.
 */
class ReportsController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsPharmacyApiResponse;

    /**
     * ReportsController constructor.
     *
     * @param PharmacyOrderService $orders
     * @param StorePortalContext $portal
     */
    public function __construct(
        private readonly PharmacyOrderService $orders,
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
        $paginator = PharmacyStorePayout::query()
            ->where('pharmacy_store_id', $store->id)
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
        $completed = [PharmacyOrderStatus::Delivered->value, PharmacyOrderStatus::Rated->value];

        $orders = PharmacyOrder::query()
            ->where('pharmacy_store_id', $store->id)
            ->whereIn('status', $completed)
            ->where('channel', '!=', PharmacyOrderChannel::Pos)
            ->whereNotNull('settlement_finalized_at')
            ->latest()
            ->limit(50)
            ->get([
                'id', 'order_no', 'created_at', 'payment_method', 'store_price',
                'admin_commission_amount', 'promo_discount_amount',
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
