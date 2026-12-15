<?php

namespace App\Support\BulkImport;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Turns a CSV, XLSX or JSON upload into one shape: a header and numbered lines of cells by column name. What the file
 * really is comes from its first bytes, not its name, so a renamed file is read as what it is (or refused).
 */
class FileReader
{
    public const MAX_BYTES = 10485760;

    public const MAX_ROWS = 10000;

    public const EXTENSIONS = ['csv', 'txt', 'xlsx', 'json'];

    /** @return array{format: string, header: list<string>, lines: list<array{0: int, 1: array<string, string>}>} */
    public function read(string $path, string $clientExtension, int $maxRows = self::MAX_ROWS): array
    {
        $extension = strtolower($clientExtension);
        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw $this->fail('Upload a .csv, .xlsx or .json file.');
        }
        if (! is_file($path) || filesize($path) === 0) {
            throw $this->fail('The file is empty.');
        }
        if (filesize($path) > self::MAX_BYTES) {
            throw $this->fail('The file is too large ('.(self::MAX_BYTES / 1048576).' MB at most).');
        }

        $format = $this->sniff($path);
        if ($extension === 'xlsx' && $format !== 'xlsx') {
            throw $this->fail('This file is not a real .xlsx spreadsheet.');
        }

        $table = match ($format) {
            'xlsx' => $this->readXlsx($path, $maxRows),
            'json' => $this->readJson($path, $maxRows),
            default => $this->readCsv($path, $maxRows),
        };

        if ($table['header'] === []) {
            throw $this->fail('The file is empty.');
        }

        return ['format' => $format] + $table;
    }

    private function sniff(string $path): string
    {
        $head = (string) file_get_contents($path, false, null, 0, 64);
        if (str_starts_with($head, "PK\x03\x04")) {
            return 'xlsx';
        }
        $head = ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $head));

        return ($head !== '' && ($head[0] === '[' || $head[0] === '{')) ? 'json' : 'csv';
    }

    private function readCsv(string $path, int $maxRows): array
    {
        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            throw $this->fail('The file must be UTF-8 text (save it as CSV UTF-8).');
        }

        // Excel in many regions writes ";" between cells.
        $firstLine = strtok($text, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);

        $header = null;
        $lines = [];
        $lineNo = 0;
        while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $lineNo++;
            if ($header === null) {
                if ($this->blank($cells)) {
                    continue;
                }
                $header = $this->header($cells);
                continue;
            }
            if ($this->blank($cells)) {
                continue;
            }
            if (count($lines) >= $maxRows) {
                fclose($stream);
                throw $this->tooMany($maxRows);
            }
            $lines[] = [$lineNo, $this->row($header, $cells)];
        }
        fclose($stream);

        return ['header' => $header ?? [], 'lines' => $lines];
    }

    private function readXlsx(string $path, int $maxRows): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $info = $reader->listWorksheetInfo($path);
            if (($info[0]['totalRows'] ?? 0) > $maxRows + 50) {
                throw $this->tooMany($maxRows);
            }
            // The first sheet is the data sheet; later sheets in the template are instructions and reference lists.
            $sheet = $reader->load($path)->getSheet(0);
            $grid = $sheet->toArray(null, false, false, false);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            throw $this->fail('This spreadsheet could not be read. Save it again as .xlsx or send a CSV.');
        }

        $header = null;
        $lines = [];
        foreach ($grid as $i => $cells) {
            if ($header === null) {
                if ($this->blank($cells)) {
                    continue;
                }
                $header = $this->header($cells);
                continue;
            }
            if ($this->blank($cells)) {
                continue;
            }
            if (count($lines) >= $maxRows) {
                throw $this->tooMany($maxRows);
            }
            $lines[] = [$i + 1, $this->row($header, $cells)];
        }

        return ['header' => $header ?? [], 'lines' => $lines];
    }

    private function readJson(string $path, int $maxRows): array
    {
        $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path)), true);
        if (! is_array($data)) {
            throw $this->fail('The JSON file is not valid.');
        }
        // A bare list, or an object wrapping the list under a key such as "products".
        if (! array_is_list($data)) {
            $data = collect($data)->first(fn ($v) => is_array($v) && array_is_list($v));
        }
        if (! is_array($data)) {
            throw $this->fail('The JSON must be a list of products, or an object holding that list (for example {"products": [...]}).');
        }
        if (count($data) > $maxRows) {
            throw $this->tooMany($maxRows);
        }

        $header = [];
        $lines = [];
        foreach ($data as $i => $record) {
            if (! is_array($record) || array_is_list($record)) {
                throw $this->fail('Item '.($i + 1).' of the JSON list is not an object.');
            }
            $row = [];
            foreach ($record as $key => $value) {
                $name = $this->normaliseName((string) $key);
                if (is_array($value)) {
                    throw $this->fail("Item ".($i + 1)." has a nested value for \"$key\"; use flat fields like the template.");
                }
                if (! in_array($name, $header, true)) {
                    $header[] = $name;
                }
                $row[$name] = $this->cell($value);
            }
            if (count(array_filter($row, fn ($v) => $v !== '')) === 0) {
                continue;
            }
            $lines[] = [$i + 1, $row];
        }

        return ['header' => $header, 'lines' => $lines];
    }

    /** @param list<mixed> $cells */
    private function blank(array $cells): bool
    {
        foreach ($cells as $c) {
            if ($c !== null && trim((string) $c) !== '') {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private function header(array $cells): array
    {
        return array_map(fn ($c) => $this->normaliseName((string) $c), $cells);
    }

    private function normaliseName(string $name): string
    {
        $name = preg_replace('/^\xEF\xBB\xBF/', '', $name);

        return str_replace([' ', '-'], '_', strtolower(trim($name, " \t\n\r\0\x0B*")));
    }

    /** @return array<string, string> */
    private function row(array $header, array $cells): array
    {
        $row = [];
        foreach ($header as $i => $name) {
            if ($name !== '') {
                $row[$name] = $this->cell($cells[$i] ?? '');
            }
        }

        return $row;
    }

    private function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value)) {
            $value = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
        }
        $value = trim((string) $value);

        // Exports prefix text that starts like a formula with an apostrophe; undo it so a round trip is exact.
        if (strlen($value) > 1 && $value[0] === "'" && in_array($value[1], ['=', '+', '-', '@'], true)) {
            $value = substr($value, 1);
        }

        return $value;
    }

    private function tooMany(int $maxRows): ValidationException
    {
        return $this->fail('Too many rows: '.$maxRows.' at most per file. Split the file and upload the parts one by one.');
    }

    private function fail(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
