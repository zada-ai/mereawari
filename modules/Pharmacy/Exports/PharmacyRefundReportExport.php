<?php

namespace Modules\Pharmacy\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class PharmacyRefundReportExport implements FromView, ShouldAutoSize
{
    use Exportable;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(
        private readonly array $rows,
        private readonly string $subtype = 'refunds',
    ) {}

    public function view(): View
    {
        return view('pharmacy-delivery::reports.refunds', [
            'rows' => $this->rows,
            'subtype' => $this->subtype,
        ]);
    }
}
