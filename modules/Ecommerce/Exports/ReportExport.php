<?php

namespace Modules\Ecommerce\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Any marketplace report as an Excel sheet: the column labels as the heading row, then the rows. Text a seller typed
 * that starts like a formula is neutralised so a spreadsheet never runs it.
 */
class ReportExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    use Exportable;

    /**
     * @param  array<int, array{key: string, label: string}>  $columns
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function __construct(private readonly string $title, private readonly array $columns, private readonly array $rows)
    {
    }

    public function headings(): array
    {
        return array_column($this->columns, 'label');
    }

    public function array(): array
    {
        return array_map(fn (array $row) => array_map(fn ($c) => self::safe($row[$c['key']] ?? ''), $this->columns), $this->rows);
    }

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $this->title), 0, 31);
    }

    public static function safe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
