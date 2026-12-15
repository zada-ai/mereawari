<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Admin-Dashboard
 *
 * Live counts of courier jobs by state.
 */
class CourierDashboardController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('courier/admin/dashboard', ['app_for' => env('APP_FOR')]);
    }

    public function stats(): JsonResponse
    {
        $byStatus = CourierOrder::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $today = CourierOrder::query()->whereDate('created_at', today());

        return response()->json([
            'by_status' => collect(CourierOrderStatus::values())->mapWithKeys(fn ($s) => [$s => (int) ($byStatus[$s] ?? 0)]),
            'created_today' => (clone $today)->count(),
            'completed_today' => CourierOrder::query()->where('status', CourierOrderStatus::Completed->value)->whereDate('updated_at', today())->count(),
            'revenue_today' => (float) CourierOrder::query()->where('status', CourierOrderStatus::Completed->value)->whereDate('updated_at', today())->sum('total_price'),
            'partial_refunds_manual' => [
                'count' => CourierOrder::query()->where('partial_refund_status', 'manual')->count(),
                'amount' => (float) CourierOrder::query()->where('partial_refund_status', 'manual')->sum('partial_refund_amount'),
            ],
            'cod_payouts' => [
                'held' => (float) CourierOrder::query()->where('cod_payout_status', 'held')->sum('cod_payout_amount'),
                'manual' => (float) CourierOrder::query()->where('cod_payout_status', 'manual')->sum('cod_payout_amount'),
                'manual_count' => CourierOrder::query()->where('cod_payout_status', 'manual')->count(),
                'withheld' => (float) CourierOrder::query()->where('cod_payout_status', 'withheld')->sum('cod_payout_amount'),
            ],
            'cod_pending' => (float) CourierOrder::query()->where('status', CourierOrderStatus::Completed->value)->where('cod_amount', '>', 0)->where('cod_collected', false)->sum('cod_amount'),
        ]);
    }
}
