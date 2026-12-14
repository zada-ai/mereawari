<?php

namespace Modules\Pharmacy\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Enums\PharmacyOrderChannel;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyStorePayout;
use Modules\Pharmacy\Services\PharmacyOrderService;

/**
 * @group Pharmacy-Store-Reports
 *
 * Store portal sales reports, payout history, and earnings breakdown.
 */
class ReportsController extends Controller
{
    use ResolvesStorePortal;

    public function __construct(private readonly PharmacyOrderService $orders)
    {
    }

    /**
     * Render the reports page with payout summary for the active branch.
     */
    public function index(): Response
    {
        $this->requireReportsAccess();

        $store = $this->portal()->currentStore();
        $payout = $store ? $this->orders->payoutSummary($store) : [
            'pending_amount' => 0,
            'paid_amount' => 0,
            'pending_count' => 0,
            'paid_count' => 0,
            'total_earnings' => 0,
            'minimum_payout_amount' => 500,
            'amount_until_minimum' => 500,
            'payout_schedule' => 'weekly',
            'has_payout_account' => false,
        ];

        return Inertia::render('pharmacy-delivery/store/reports/index', array_merge($this->portalPageProps(), [
            'payoutSummary' => $payout,
        ]));
    }

    /**
     * Return report stats, top items, and payout summary for a date range.
     */
    public function data(Request $request): JsonResponse
    {
        $this->requireReportsAccess();

        $store = $this->ownedStore();
        $range = $this->orders->resolveReportRange(
            $request->string('period')->toString() ?: 'today',
            $request->string('date_from')->toString() ?: null,
            $request->string('date_to')->toString() ?: null,
        );

        return response()->json([
            'stats' => $this->orders->reportStats($store, $range['from'], $range['to']),
            'top_items' => $this->orders->topSellingItems($store, $range['from'], $range['to']),
            'payout' => $this->orders->payoutSummary($store),
        ]);
    }

    /**
     * Paginated payout history for the active branch.
     */
    public function payoutHistory(Request $request): JsonResponse
    {
        $this->requireReportsAccess();

        $store = $this->ownedStore();
        $paginator = PharmacyStorePayout::query()
            ->where('pharmacy_store_id', $store->id)
            ->latest()
            ->paginate(min(max((int) $request->input('limit', 10), 1), 50));

        return response()->json([
            'results' => $paginator->items(),
            'paginator' => $paginator,
        ]);
    }

    /**
     * Return recent settled orders for earnings breakdown.
     */
    public function earningsBreakdown(Request $request): JsonResponse
    {
        $this->requireReportsAccess();

        $store = $this->ownedStore();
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

        return response()->json(['orders' => $orders]);
    }
}
