<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\Request;
use Modules\Ecommerce\Services\EcommerceDashboardAnalyticsService;

/**
 * @group Ecommerce-Admin-Dashboard
 *
 * Marketplace overview: period KPIs with the previous period, what needs a person, the live funnel, trends, top sellers,
 * products, hours and zones, customers, driver cash, return and cancel reasons and delivery speed. Filters: period,
 * seller, zone and payment method.
 */
class DashboardController extends Controller
{
    public function __construct(private readonly EcommerceDashboardAnalyticsService $analytics)
    {
    }

    public function index(Request $request): Response
    {
        return Inertia::render('ecommerce/admin/dashboard', [
            'moduleVersion' => config('ecommerce.version', '0.1.0'),
            'moduleName' => 'Ecommerce',
            'dashboard' => $this->analytics->build($this->filters($request)),
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['dashboard' => $this->analytics->build($this->filters($request))]);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'preset' => ['nullable', 'in:today,7d,30d,mtd,custom'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'seller_id' => ['nullable', 'integer', 'min:1'],
            'zone_id' => ['nullable', 'string', 'max:64'],
            'payment_method' => ['nullable', 'in:cod,wallet,online'],
        ]);

        return $v;
    }
}
