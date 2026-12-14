<?php

namespace Modules\Grocery\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class GroceryOrderReportExport implements FromView, ShouldAutoSize
{
    use Exportable;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(private readonly array $rows) {}

    public function view(): View
    {
        return view('grocery-delivery::reports.orders', ['rows' => $this->rows]);
    }
}
