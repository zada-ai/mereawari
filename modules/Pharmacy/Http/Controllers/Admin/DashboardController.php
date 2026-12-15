<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Services\AdminDashboardAnalyticsService;

/**
 * @group Pharmacy-Admin-Dashboard
 *
 * Pharmacy admin analytics dashboard (KPIs, filters, live stats). Mirrors
 * FoodDelivery's dashboard shape and richness.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly AdminDashboardAnalyticsService $analytics,
    ) {}

    public function index(Request $request): Response
    {
        $dashboard = $this->analytics->build($this->filtersFromRequest($request));

        return Inertia::render('pharmacy-delivery/admin/dashboard', [
            'moduleVersion' => config('pharmacy.version', '0.1.0'),
            'moduleName' => 'Pharmacy',
            'dashboard' => $dashboard,
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        return response()->json([
            'dashboard' => $this->analytics->build($this->filtersFromRequest($request)),
        ]);
    }

    /**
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
