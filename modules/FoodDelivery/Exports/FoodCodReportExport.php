<?php

namespace Modules\FoodDelivery\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class FoodCodReportExport implements FromView, ShouldAutoSize
{
    use Exportable;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(
        private readonly array $rows,
        private readonly string $subtype = 'pending',
    ) {}

    public function view(): View
    {
        return view('food-delivery::reports.cod', [
            'rows' => $this->rows,
            'subtype' => $this->subtype,
        ]);
    }
}
