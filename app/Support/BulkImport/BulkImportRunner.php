<?php

namespace App\Support\BulkImport;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Runs a parsed file through an adapter. Every run, preview or real, does the full work inside one outer transaction,
 * so the preview is exactly what a real run would do (duplicate keys, new categories, unchanged rows); a preview then
 * rolls the lot back. Each product has its own savepoint: a bad product is reported and skipped, the rest still import,
 * unless the seller asked to stop at the first problem, which writes nothing at all.
 */
class BulkImportRunner
{
    public const MODES = ['upsert', 'create_only', 'update_only'];

    /** Products per transaction when saving for real, so a big file shows progress and never holds one huge lock. */
    public const CHUNK = 200;

    /**
     * @param  array{header: list<string>, lines: list<array{0: int, 1: array<string, string>}>}  $table
     * @param  (callable(int, int): void)|null  $progress  called after each saved chunk with products done and total
     * @return array{applied: bool, dry_run: bool, mode: string, summary: array<string, int>, rows: list<array<string, mixed>>}
     *
     * @throws ValidationException when the header lacks a required column
     */
    public function run(ImportAdapter $adapter, array $table, string $mode, bool $apply, bool $stopOnError = false, ?callable $progress = null): array
    {
        if (! in_array($mode, self::MODES, true)) {
            throw ValidationException::withMessages(['mode' => 'Unknown import mode.']);
        }
        $this->checkHeader($adapter, $table['header']);

        $units = $adapter->group($table['lines']);

        $rows = [];
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => 0];
        $failed = false;

        if ($apply && ! $stopOnError) {
            // Saved a chunk at a time: each chunk is its own transaction, so progress is visible and finished work stays.
            foreach (array_chunk($units, self::CHUNK) as $chunk) {
                DB::transaction(function () use ($chunk, $adapter, $mode, &$rows, &$counts) {
                    foreach ($chunk as $unit) {
                        $this->one($adapter, $unit, $mode, $rows, $counts);
                    }
                });
                if ($progress) {
                    $progress(count($rows), count($units));
                }
            }
        } else {
            // A preview, or "stop at the first problem": one transaction, rolled back unless every product is fine.
            DB::beginTransaction();
            try {
                foreach ($units as $unit) {
                    $this->one($adapter, $unit, $mode, $rows, $counts);
                }
                $failed = $stopOnError && $counts['errors'] > 0;
                if (! $apply || $failed) {
                    DB::rollBack();
                } else {
                    DB::commit();
                }
            } catch (Throwable $e) {
                DB::rollBack();
                throw $e;
            }
            if ($apply && ! $failed && $progress) {
                $progress(count($rows), count($units));
            }
        }

        return [
            'applied' => $apply && ! $failed,
            'dry_run' => ! $apply,
            'mode' => $mode,
            'summary' => ['rows' => count($table['lines']), 'products' => count($units)] + $counts + $adapter->extraSummary(),
            'rows' => $rows,
        ];
    }

    /** One product in its own savepoint: a bad one is reported and skipped, the rest carry on. */
    private function one(ImportAdapter $adapter, array $unit, string $mode, array &$rows, array &$counts): void
    {
        $entry = ['line' => $unit['lines'][0] ?? 0, 'key' => $unit['key']];

        if (isset($unit['error'])) {
            $counts['errors']++;
            $rows[] = $entry + ['action' => 'error', 'errors' => [$unit['error']]];

            return;
        }

        try {
            $result = DB::transaction(fn () => $adapter->apply($unit, $mode));
        } catch (ImportRowException $e) {
            $counts['errors']++;
            $rows[] = $entry + ['action' => 'error', 'errors' => $e->messages];

            return;
        }

        $counts[$result['action']]++;
        $rows[] = $entry + $result + ['errors' => []];
    }

    /** @param list<string> $header */
    private function checkHeader(ImportAdapter $adapter, array $header): void
    {
        $known = array_column($adapter->columns(), 'name');
        $key = $known[0];
        if (! in_array($key, $header, true)) {
            throw ValidationException::withMessages(['file' => "The file has no \"$key\" column. Download the template to see the expected columns."]);
        }
        if (count(array_intersect($header, $known)) < 2) {
            throw ValidationException::withMessages(['file' => 'None of the expected columns were found. Download the template to see them.']);
        }
    }
}
