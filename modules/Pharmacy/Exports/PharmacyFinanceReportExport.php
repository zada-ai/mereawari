<?php

namespace Modules\Pharmacy\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class PharmacyFinanceReportExport implements FromView, ShouldAutoSize
{
    use Exportable;

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $summary
     */
    public function __construct(
        private readonly array $rows,
        private readonly array $summary = [],
    ) {}

    public function view(): View
    {
        return view('pharmacy-delivery::reports.finance', [
            'rows' => $this->rows,
            'summary' => $this->summary,
        ]);
    }
}
