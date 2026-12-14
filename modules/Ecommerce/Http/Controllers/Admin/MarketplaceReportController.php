<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus;
use Modules\Ecommerce\Exports\ReportExport;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceReportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @group Ecommerce-Admin-Reports
 *
 * Sales, orders, finance, refunds, sellers, categories and payouts for a date range (or a quick choice such as last 7
 * days), as a table, as CSV and as Excel. Read-only: anyone who can open the marketplace admin can read them.
 */
class MarketplaceReportController extends Controller
{
    public function __construct(private readonly EcommerceReportService $reports)
    {
    }

    public function index(): Response
    {
        return Inertia::render('ecommerce/admin/reports/index', [
            'app_for' => env('APP_FOR'),
            'sellers' => EcommerceStore::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => array_values(array_filter(array_map(fn ($c) => $c->value, EcommerceSubOrderStatus::cases()), fn ($v) => $v !== EcommerceSubOrderStatus::PendingPayment->value)),
            'payments' => EcommerceReportService::PAYMENTS,
            'presets' => EcommerceReportService::PRESETS,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        [$v, $from, $to, $filters] = $this->query($request);
        [$start, $end] = $this->reports->range($from, $to);

        return response()->json(['range' => ['from' => $start->toDateString(), 'to' => $end->toDateString()]] + $this->reports->build($v['report'], $from, $to, $filters, EcommerceReportService::PREVIEW_LIMIT)
            + ['preview_limit' => $v['report'] === 'orders' ? EcommerceReportService::PREVIEW_LIMIT : null]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse|\Illuminate\Http\Response
    {
        [$v, $from, $to, $filters] = $this->query($request);
        $report = $this->reports->build($v['report'], $from, $to, $filters, EcommerceReportService::EXPORT_LIMIT);
        [$start, $end] = $this->reports->range($from, $to);
        $base = "marketplace-{$v['report']}-{$start->toDateString()}-to-{$end->toDateString()}";

        if (($v['format'] ?? 'csv') === 'xlsx') {
            return Excel::download(new ReportExport($v['report'], $report['columns'], $report['rows']), "{$base}.xlsx");
        }

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_column($report['columns'], 'label'));
            foreach ($report['rows'] as $row) {
                // A spreadsheet runs text that starts with = + - @ as a formula: neutralise names a seller typed.
                fputcsv($out, array_map(fn ($k) => ReportExport::safe($row[$k['key']] ?? ''), $report['columns']));
            }
            fclose($out);
        }, "{$base}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: array<string, mixed>, 1: ?string, 2: ?string, 3: array<string, mixed>} validated input, the resolved dates and the filters */
    private function query(Request $request): array
    {
        $v = $this->validated($request);
        [$from, $to] = $this->reports->resolvePreset($v['preset'] ?? null, $v['from'] ?? null, $v['to'] ?? null);

        return [$v, $from, $to, array_filter([
            'seller_id' => $v['seller_id'] ?? null,
            'status' => $v['status'] ?? null,
            'payment' => $v['payment'] ?? null,
        ], fn ($x) => $x !== null && $x !== '')];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'report' => ['required', 'in:'.implode(',', EcommerceReportService::REPORTS)],
            'preset' => ['nullable', 'in:'.implode(',', EcommerceReportService::PRESETS)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'seller_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:'.implode(',', array_map(fn ($c) => $c->value, EcommerceSubOrderStatus::cases()))],
            'payment' => ['nullable', 'in:'.implode(',', EcommerceReportService::PAYMENTS)],
            'format' => ['nullable', 'in:csv,xlsx'],
        ]);
    }
}
