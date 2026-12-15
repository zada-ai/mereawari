<?php

namespace Modules\Courier\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * The same table the page shows, as a CSV or Excel file: one heading per column, one line per row.
 */
class CourierReportExport implements FromArray, WithHeadings, ShouldAutoSize
{
    use Exportable;

    /**
     * @param  list<array{key: string, label: string}>  $columns
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(private readonly array $columns, private readonly array $rows)
    {
    }

    public function headings(): array
    {
        return array_column($this->columns, 'label');
    }

    public function array(): array
    {
        return array_map(
            fn (array $row) => array_map(fn (array $c) => $row[$c['key']] ?? '', $this->columns),
            $this->rows,
        );
    }
}
