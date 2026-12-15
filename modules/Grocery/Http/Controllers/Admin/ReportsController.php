<?php

namespace Modules\Grocery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Grocery\Exports\GroceryFinanceReportExport;
use Modules\Grocery\Exports\GroceryOrderReportExport;
use Modules\Grocery\Exports\GroceryPayoutReportExport;
use Modules\Grocery\Exports\GroceryRefundReportExport;
use Modules\Grocery\Exports\GroceryStorePerformanceExport;
use Modules\Grocery\Services\AdminReportsService;

/**
 * @group Grocery-Admin-Reports
 *
 * Admin reports hub: preview data and export orders, finance, stores, payouts, refunds.
 * No "cod" report type here — the driver COD ledger is shared/core across verticals and
 * already reported platform-wide from Food's cod-settlements admin page.
 */
class ReportsController extends Controller
{
    public function __construct(
        private readonly AdminReportsService $reports,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $this->reports->normalizeFilters($this->inputFilters($request));

        return Inertia::render('grocery-delivery/admin/reports/index', [
            'filters' => $filters,
            'filterOptions' => $this->reports->filterOptions(),
            'initialType' => $request->string('type')->toString() ?: 'orders',
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $validated = $this->validateReportRequest($request);
        $filters = $this->reports->normalizeFilters($validated);
        $type = $validated['type'];
        $subtype = $validated['subtype'] ?? '';

        $payload = $this->reports->build($type, $filters, 50, $subtype);

        return response()->json([
            'type' => $type,
            'subtype' => $subtype,
            'filters' => $filters,
            'summary' => $payload['summary'],
            'rows' => $payload['rows'],
            'total' => $payload['total'],
        ]);
    }

    public function export(Request $request)
    {
        $validated = $this->validateReportRequest($request, true);
        $filters = $this->reports->normalizeFilters($validated);
        $type = $validated['type'];
        $subtype = $validated['subtype'] ?? '';
        $format = $validated['file_format'];

        $payload = $this->reports->build($type, $filters, null, $subtype);
        $rows = $payload['rows'];
        $summary = $payload['summary'];

        $basename = sprintf('grocery-%s-%s-to-%s', $type, $filters['date_from'], $filters['date_to']);

        $export = match ($type) {
            'orders' => new GroceryOrderReportExport($rows),
            'finance' => new GroceryFinanceReportExport($rows, $summary),
            'stores' => new GroceryStorePerformanceExport($rows),
            'payouts' => new GroceryPayoutReportExport($rows),
            'refunds' => new GroceryRefundReportExport($rows, $subtype ?: 'refunds'),
            default => null,
        };

        if ($export === null) {
            return response()->json(['error' => 'Invalid report type'], 400);
        }

        if ($format === 'pdf') {
            $view = match ($type) {
                'finance' => 'grocery-delivery::reports.finance',
                'orders' => 'grocery-delivery::reports.orders',
                'stores' => 'grocery-delivery::reports.stores',
                'payouts' => 'grocery-delivery::reports.payouts',
                'refunds' => 'grocery-delivery::reports.refunds',
                default => 'grocery-delivery::reports.orders',
            };

            $pdf = Pdf::loadView($view, [
                'rows' => $rows,
                'summary' => $summary,
                'subtype' => $subtype,
            ]);

            return $pdf->download($basename.'.pdf');
        }

        if ($format === 'csv') {
            return Excel::download($export, $basename.'.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return Excel::download($export, $basename.'.xlsx');
    }

    /**
     * @return array<string, mixed>
     */
    private function inputFilters(Request $request): array
    {
        return [
            'preset' => $request->input('preset', '7d'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'store_id' => $request->input('store_id'),
            'zone_id' => $request->input('zone_id'),
            'payment_method' => $request->input('payment_method'),
            'status' => $request->input('status'),
            'channel' => $request->input('channel'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateReportRequest(Request $request, bool $requireFormat = false): array
    {
        $rules = [
            'type' => ['required', 'string', Rule::in(['orders', 'finance', 'stores', 'payouts', 'refunds'])],
            'subtype' => ['nullable', 'string', Rule::in(['refunds', 'cancellations'])],
            'preset' => ['nullable', 'string', Rule::in(['today', '7d', '30d', 'mtd', 'custom'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'store_id' => ['nullable', 'integer'],
            'zone_id' => ['nullable', 'integer'],
            'payment_method' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'channel' => ['nullable', 'string'],
        ];

        if ($requireFormat) {
            $rules['file_format'] = ['required', 'string', Rule::in(['csv', 'xlsx', 'pdf'])];
        }

        return $request->validate($rules);
    }
}
