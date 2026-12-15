<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Services\AdminDashboardAnalyticsService;

/**
 * @group Food-Admin-Dashboard
 *
 * Food delivery admin analytics dashboard (KPIs, filters, live stats).
 */
class DashboardController extends Controller
{
    /**
     * DashboardController constructor.
     *
     * @param  AdminDashboardAnalyticsService  $analytics
     */
    public function __construct(
        private readonly AdminDashboardAnalyticsService $analytics,
    ) {}

    /**
     * Render the food delivery admin dashboard Inertia page with analytics payload.
     */
    public function index(Request $request): Response
    {
        $dashboard = $this->analytics->build($this->filtersFromRequest($request));

        return Inertia::render('food-delivery/admin/dashboard', [
            'moduleVersion' => config('food-delivery.version', '0.1.0'),
            'moduleName' => config('food-delivery.name', 'Food Delivery'),
            'userWebEnabled' => (int) get_settings(config('food-delivery.user_web_setting_key')) === 1,
            'dashboard' => $dashboard,
            // Back-compat for any consumers expecting legacy `kpis` shape
            'kpis' => [
                'open_orders_by_status' => $dashboard['attention']['open_orders_by_status'],
                'open_orders_total' => $dashboard['attention']['open_orders_total'],
                'unaccepted_placed_count' => $dashboard['attention']['unaccepted_placed_count'],
                'unaccepted_threshold_mins' => $dashboard['attention']['unaccepted_threshold_mins'],
                'pending_refunds_count' => $dashboard['attention']['pending_refunds_count'],
                'cod_outstanding_sum' => $dashboard['attention']['cod_outstanding_sum'],
            ],
        ]);
    }

    /**
     * Return dashboard analytics as JSON for live refresh / polling.
     */
    public function stats(Request $request): JsonResponse
    {
        return response()->json([
            'dashboard' => $this->analytics->build($this->filtersFromRequest($request)),
        ]);
    }

    /**
     * Normalize query/body filters into the analytics service input shape.
     *
     * @return array<string, mixed>
     */
    private function filtersFromRequest(Request $request): array
    {
        return [
            'preset' => $request->input('preset', '7d'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'store_id' => $request->filled('store_id') ? (int) $request->input('store_id') : null,
            'zone_id' => $request->filled('zone_id') ? (int) $request->input('zone_id') : null,
            'payment_method' => $request->input('payment_method') ?: null,
            'status' => $request->input('status') ?: null,
            'channel' => $request->input('channel') ?: null,
        ];
    }
}
