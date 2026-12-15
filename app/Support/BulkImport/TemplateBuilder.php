<?php

namespace App\Support\BulkImport;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads for the importer: the blank template (header, a sample row, and in the spreadsheet a sheet of instructions
 * and a sheet of the seller's own reference lists) and an export of the current catalogue in the same shape, so a
 * seller can edit it and send it back.
 */
class TemplateBuilder
{
    public const FORMATS = ['xlsx', 'csv', 'json'];

    public function template(ImportAdapter $adapter, string $format, string $baseName): StreamedResponse
    {
        $header = array_column($adapter->columns(), 'name');

        return $this->stream($adapter, $format, $baseName.'-template', $header, $adapter->exampleRows(), true);
    }

    public function export(ImportAdapter $adapter, string $format, string $baseName): StreamedResponse
    {
        [$header, $rows] = $adapter->export();

        return $this->stream($adapter, $format, $baseName.'-'.now()->toDateString(), $header, $rows, false);
    }

    private function stream(ImportAdapter $adapter, string $format, string $name, array $header, iterable $rows, bool $withHelp): StreamedResponse
    {
        return match ($format) {
            'csv' => response()->streamDownload(function () use ($header, $rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // so Excel opens it as UTF-8
                fputcsv($out, $header, ',', '"', '');
                foreach ($rows as $row) {
                    fputcsv($out, array_map([$this, 'safeCsv'], $row), ',', '"', '');
                }
                fclose($out);
            }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']),

            'json' => response()->streamDownload(function () use ($header, $rows) {
                $items = [];
                foreach ($rows as $row) {
                    $items[] = array_combine($header, array_pad(array_slice(array_values($row), 0, count($header)), count($header), null));
                }
                echo json_encode(['products' => $items], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }, $name.'.json', ['Content-Type' => 'application/json']),

            default => response()->streamDownload(function () use ($adapter, $header, $rows, $withHelp) {
                (new Xlsx($this->workbook($adapter, $header, $rows, $withHelp)))->save('php://output');
            }, $name.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
        };
    }

    /** Text that starts like a formula would run in a spreadsheet; mark it as plain text. */
    private function safeCsv(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
    }

    private function workbook(ImportAdapter $adapter, array $header, iterable $rows, bool $withHelp): Spreadsheet
    {
        $book = new Spreadsheet;
        $columns = $adapter->columns();
        $index = array_flip($header);

        $data = $book->getActiveSheet()->setTitle('Products');
        foreach ($header as $i => $name) {
            $data->setCellValueExplicit([$i + 1, 1], $name, DataType::TYPE_STRING);
            $required = collect($columns)->firstWhere('name', $name)['required'] ?? false;
            $data->getStyle([$i + 1, 1])->getFont()->setBold(true);
            $data->getStyle([$i + 1, 1])->getFill()->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB($required ? 'FFE0B2' : 'E3F2FD');
            $data->getColumnDimensionByColumn($i + 1)->setWidth(max(14, strlen($name) + 4));
        }
        $data->freezePane('A2');

        $r = 2;
        foreach ($rows as $row) {
            foreach (array_values($row) as $c => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                // Explicit text for strings: a name like "=1+1" must never become a formula.
                if (is_string($value)) {
                    $data->setCellValueExplicit([$c + 1, $r], $value, DataType::TYPE_STRING);
                } else {
                    $data->setCellValue([$c + 1, $r], $value);
                }
            }
            $r++;
        }

        // Dropdowns for columns that only accept a fixed list.
        foreach ($columns as $col) {
            if (empty($col['allowed']) || ! isset($index[$col['name']])) {
                continue;
            }
            $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index[$col['name']] + 1);
            $validation = $data->getCell($letter.'2')->getDataValidation();
            $validation->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
                ->setFormula1('"'.implode(',', $col['allowed']).'"');
            for ($row = 3; $row <= 500; $row++) {
                $data->getCell($letter.$row)->setDataValidation(clone $validation);
            }
        }

        if ($withHelp) {
            $help = $book->createSheet()->setTitle('Instructions');
            $lines = [
                ['Bulk product upload'],
                ['1. Fill the Products sheet, one row per product. Delete the sample row(s) first.'],
                ['2. Orange headers are required when a product is created; blue headers are optional.'],
                ['3. Rows are matched by "'.($columns[0]['name'] ?? '').'". A match updates that product; no match creates a new one.'],
                ['4. When updating, leave a cell blank to keep the current value. Type none to clear an optional text/price value.'],
                ['5. Save as .xlsx (or export CSV UTF-8) and upload it. You always get a preview before anything is saved.'],
                ['6. Pictures: put a public web link in the picture column (image_url / image_urls), OR upload a .zip of pictures together with this file. In the ZIP, name each picture after the product (its SKU, or the item name for a menu), or write the picture file name in image_file. The hint section on the upload page has the full rules.'],
                [],
                ['Column', 'Required', 'Type', 'Allowed values', 'Description', 'Example'],
            ];
            foreach ($lines as $i => $line) {
                foreach ($line as $c => $v) {
                    $help->setCellValueExplicit([$c + 1, $i + 1], (string) $v, DataType::TYPE_STRING);
                }
            }
            $help->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $help->getStyle('A9:F9')->getFont()->setBold(true);
            $row = 10;
            foreach ($columns as $col) {
                $cells = [$col['name'], $col['required'] ? 'Yes' : 'No', $col['type'], implode(', ', $col['allowed'] ?? []), $col['description'], (string) $col['example']];
                foreach ($cells as $c => $v) {
                    $help->setCellValueExplicit([$c + 1, $row], (string) $v, DataType::TYPE_STRING);
                }
                $row++;
            }
            foreach (['A' => 22, 'B' => 10, 'C' => 12, 'D' => 28, 'E' => 70, 'F' => 22] as $letter => $w) {
                $help->getColumnDimension($letter)->setWidth($w);
            }

            $reference = $adapter->reference();
            if ($reference) {
                $sheet = $book->createSheet()->setTitle('Reference');
                $c = 1;
                foreach ($reference as $title => $values) {
                    $sheet->setCellValueExplicit([$c, 1], (string) $title, DataType::TYPE_STRING);
                    $sheet->getStyle([$c, 1])->getFont()->setBold(true);
                    foreach (array_values($values) as $i => $v) {
                        $sheet->setCellValueExplicit([$c, $i + 2], (string) $v, DataType::TYPE_STRING);
                    }
                    $sheet->getColumnDimensionByColumn($c)->setWidth(30);
                    $c++;
                }
            }
        }

        $book->setActiveSheetIndex(0);

        return $book;
    }
}
