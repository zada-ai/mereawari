<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Courier\Exports\CourierReportExport;
use Modules\Courier\Services\CourierReportsService;

/**
 * @group Courier-Admin-Reports
 *
 * Reports hub: preview a report for a date range, or download it as CSV, Excel or PDF.
 */
class CourierReportsController extends Controller
{
    public const TITLES = [
        'orders' => 'Courier orders',
        'finance' => 'Courier finance by day',
        'drivers' => 'Courier driver performance',
        'payouts' => 'Courier goods-cash payouts',
        'cancellations' => 'Courier cancellations',
        'problems' => 'Courier problem reports',
    ];

    public function __construct(private readonly CourierReportsService $reports)
    {
    }

    public function index(Request $request): Response
    {
        return Inertia::render('courier/admin/reports/index', [
            'filters' => $this->reports->normalizeFilters($request->only(['preset', 'date_from', 'date_to'])),
            'filterOptions' => $this->reports->filterOptions(),
            'initialType' => in_array($request->query('type'), CourierReportsService::TYPES, true) ? $request->query('type') : 'orders',
            'types' => collect(self::TITLES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $v = $this->validated($request);
        $filters = $this->reports->normalizeFilters($v);
        $payload = $this->reports->build($v['type'], $filters, 50);

        return response()->json(['type' => $v['type'], 'filters' => $filters] + $payload);
    }

    public function export(Request $request)
    {
        $v = $this->validated($request, true);
        $filters = $this->reports->normalizeFilters($v);
        $payload = $this->reports->build($v['type'], $filters, null);
        $basename = sprintf('courier-%s-%s-to-%s', $v['type'], $filters['date_from'], $filters['date_to']);

        if ($v['file_format'] === 'pdf') {
            return Pdf::loadView('courier::reports.table', [
                'title' => self::TITLES[$v['type']],
                'period' => $filters['date_from'].' to '.$filters['date_to'],
                'columns' => $payload['columns'],
                'summary' => $payload['summary'],
                'rows' => $payload['rows'],
            ])->setPaper('a4', 'landscape')->download($basename.'.pdf');
        }

        $export = new CourierReportExport($payload['columns'], $payload['rows']);

        return $v['file_format'] === 'csv'
            ? Excel::download($export, $basename.'.csv', \Maatwebsite\Excel\Excel::CSV)
            : Excel::download($export, $basename.'.xlsx');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $withFormat = false): array
    {
        return $request->validate([
            'type' => ['required', 'string', Rule::in(CourierReportsService::TYPES)],
            'preset' => ['nullable', 'string', Rule::in(CourierReportsService::PRESETS)],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'zone_id' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'payment_method' => ['nullable', 'string'],
            'channel' => ['nullable', 'string'],
        ] + ($withFormat ? ['file_format' => ['required', 'string', Rule::in(['csv', 'xlsx', 'pdf'])]] : []));
    }
}
