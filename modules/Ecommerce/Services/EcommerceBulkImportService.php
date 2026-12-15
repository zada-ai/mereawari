<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceStore;

/**
 * @group Ecommerce-Service-BulkImport
 *
 * A seller changes price, compare-at price and stock of many existing variants at once from a CSV, matched by SKU.
 * All or nothing: if any row is wrong nothing is written and every wrong row is reported, so the seller fixes the file
 * and sends it again. A blank cell leaves that value alone; `none` in compare_at_price clears it. Stock can never go
 * below what open orders already hold (the same rule as the single-variant editor), and the work runs under row locks
 * so it cannot race a checkout.
 *
 * Columns: sku (required) plus any of price, compare_at_price, stock_qty. Other columns (product, variant, reserved
 * as exported) are ignored so an exported file can be edited and sent back.
 */
class EcommerceBulkImportService
{
    public const MAX_ROWS = 2000;

    public const MAX_BYTES = 1048576;

    private const EDITABLE = ['price', 'compare_at_price', 'stock_qty'];

    /** @return array{0: list<string>, 1: iterable<list<string|int|float|null>>} header and rows of the seller's current catalogue */
    public function export(EcommerceStore $store): array
    {
        $header = ['sku', 'product', 'variant', 'price', 'compare_at_price', 'stock_qty', 'reserved_qty'];
        $rows = (function () use ($store) {
            $query = EcommerceProductVariant::query()->where('ecommerce_store_id', $store->id)
                ->with(['product:id,name', 'optionValues'])->orderBy('id');
            foreach ($query->lazyById(500) as $v) {
                yield [$v->sku, $v->product?->name, $v->optionLabel(), $v->price, $v->compare_at_price, $v->stock_qty, $v->reserved_qty];
            }
        })();

        return [$header, $rows];
    }

    /**
     * @return array{applied: bool, dry_run: bool, summary: array{rows: int, changed: int, unchanged: int, errors: int}, rows: list<array<string, mixed>>}
     *
     * @throws ValidationException when the file as a whole cannot be read
     */
    public function run(EcommerceStore $store, string $csv, bool $apply): array
    {
        $table = $this->parse($csv);

        if (! $apply) {
            return $this->result($this->plan($store, $table, false)['rows'], false, true);
        }

        $applied = DB::transaction(function () use ($store, $table) {
            $plan = $this->plan($store, $table, true);
            if ($plan['errors'] > 0) {
                return $this->result($plan['rows'], false, false);
            }
            foreach ($plan['writes'] as $variantId => $changes) {
                $variant = $plan['variants'][$variantId];
                $variant->fill($changes)->save();
            }

            return $this->result($plan['rows'], true, false);
        });

        if ($applied['applied']) {
            Log::info('ecommerce bulk import applied', ['store_id' => $store->id, 'changed' => $applied['summary']['changed']]);
        }

        return $applied;
    }

    /** @return array{header: list<string>, lines: list<array{0: int, 1: array<string, string>}>} */
    private function parse(string $csv): array
    {
        if (strlen($csv) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'The file is too large (1 MB at most).']);
        }
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (! mb_check_encoding($csv, 'UTF-8')) {
            throw ValidationException::withMessages(['file' => 'The file must be UTF-8 text (save it as CSV UTF-8).']);
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);

        $header = null;
        $lines = [];
        $lineNo = 0;
        while (($cells = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $lineNo++;
            if ($cells === [null] || count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if ($header === null) {
                $header = array_map(fn ($c) => strtolower(trim((string) $c)), $cells);
                continue;
            }
            if (count($lines) >= self::MAX_ROWS) {
                fclose($stream);
                throw ValidationException::withMessages(['file' => 'Too many rows: '.self::MAX_ROWS.' at most per file.']);
            }
            $row = [];
            foreach ($header as $i => $name) {
                $row[$name] = $this->clean($cells[$i] ?? '');
            }
            $lines[] = [$lineNo, $row];
        }
        fclose($stream);

        if ($header === null) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }
        if (! in_array('sku', $header, true)) {
            throw ValidationException::withMessages(['file' => 'The first row must name the columns, and one of them must be "sku".']);
        }
        if (array_intersect(self::EDITABLE, $header) === []) {
            throw ValidationException::withMessages(['file' => 'Add at least one column to change: price, compare_at_price or stock_qty.']);
        }
        if (count($lines) === 0) {
            throw ValidationException::withMessages(['file' => 'The file has no rows.']);
        }

        return ['header' => $header, 'lines' => $lines];
    }

    /** Trim, and undo the apostrophe our own export puts in front of text a spreadsheet would run as a formula. */
    private function clean(mixed $cell): string
    {
        $cell = trim((string) $cell);
        if (strlen($cell) > 1 && $cell[0] === "'" && in_array($cell[1], ['=', '+', '-', '@'], true)) {
            $cell = substr($cell, 1);
        }

        return $cell;
    }

    /**
     * @param  array{header: list<string>, lines: list<array{0: int, 1: array<string, string>}>}  $table
     * @return array{rows: list<array<string, mixed>>, errors: int, writes: array<int, array<string, mixed>>, variants: array<int, EcommerceProductVariant>}
     */
    private function plan(EcommerceStore $store, array $table, bool $lock): array
    {
        $skus = array_values(array_unique(array_filter(array_map(fn ($l) => $l[1]['sku'] ?? '', $table['lines']), fn ($s) => $s !== '')));
        $query = EcommerceProductVariant::query()->where('ecommerce_store_id', $store->id)->whereIn('sku', $skus)->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $variants = $query->get()->keyBy('sku');

        $seen = [];
        $rows = [];
        $writes = [];
        $byId = [];
        $errors = 0;

        foreach ($table['lines'] as [$lineNo, $cells]) {
            $sku = $cells['sku'] ?? '';
            $problems = [];
            $changes = [];
            $variant = null;

            if ($sku === '') {
                $problems[] = 'sku is empty.';
            } elseif (isset($seen[$sku])) {
                $problems[] = "sku appears twice (first on line {$seen[$sku]}).";
            } elseif (! $variant = $variants->get($sku)) {
                $problems[] = 'no variant with this sku in your catalogue.';
            }
            if ($sku !== '') {
                $seen[$sku] ??= $lineNo;
            }

            if ($variant) {
                $price = $variant->price;
                $compare = $variant->compare_at_price;

                if (($cells['price'] ?? '') !== '') {
                    $v = $this->money($cells['price']);
                    $v === null ? $problems[] = 'price must be a number from 0 with at most 2 decimals.' : $price = $v;
                }
                if (($cells['compare_at_price'] ?? '') !== '') {
                    if (strtolower($cells['compare_at_price']) === 'none') {
                        $compare = null;
                    } else {
                        $v = $this->money($cells['compare_at_price']);
                        $v === null ? $problems[] = 'compare_at_price must be a number from 0 with at most 2 decimals, or "none".' : $compare = $v;
                    }
                }
                if ($compare !== null && (float) $compare < (float) $price) {
                    $problems[] = 'compare_at_price must not be lower than the price.';
                }

                $stock = $variant->stock_qty;
                if (($cells['stock_qty'] ?? '') !== '') {
                    if (! preg_match('/^\d{1,8}$/', $cells['stock_qty']) || (int) $cells['stock_qty'] > 10000000) {
                        $problems[] = 'stock_qty must be a whole number from 0 to 10,000,000.';
                    } elseif ((int) $cells['stock_qty'] < (int) $variant->reserved_qty) {
                        $problems[] = "{$variant->reserved_qty} unit(s) are held by open orders; stock cannot go below that.";
                    } else {
                        $stock = (int) $cells['stock_qty'];
                    }
                }

                if (! $problems) {
                    foreach (['price' => $price, 'compare_at_price' => $compare, 'stock_qty' => $stock] as $field => $new) {
                        $old = $variant->{$field};
                        $same = $new === null || $old === null ? $new === $old : abs((float) $new - (float) $old) < 0.0001;
                        if (! $same) {
                            $changes[$field] = ['from' => $old, 'to' => $new];
                        }
                    }
                }
            }

            $errors += $problems ? 1 : 0;
            if ($variant && ! $problems && $changes) {
                $writes[$variant->id] = array_map(fn ($c) => $c['to'], $changes);
                $byId[$variant->id] = $variant;
            }
            $rows[] = [
                'line' => $lineNo,
                'sku' => $sku,
                'status' => $problems ? 'error' : ($changes ? 'changed' : 'unchanged'),
                'changes' => $changes,
                'errors' => $problems,
            ];
        }

        return ['rows' => $rows, 'errors' => $errors, 'writes' => $writes, 'variants' => $byId];
    }

    /** A price with at most two decimals, or null. */
    private function money(string $value): ?string
    {
        return preg_match('/^\d{1,8}(\.\d{1,2})?$/', $value) ? $value : null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{applied: bool, dry_run: bool, summary: array{rows: int, changed: int, unchanged: int, errors: int}, rows: list<array<string, mixed>>}
     */
    private function result(array $rows, bool $applied, bool $dryRun): array
    {
        $count = fn (string $status) => count(array_filter($rows, fn ($r) => $r['status'] === $status));

        return [
            'applied' => $applied,
            'dry_run' => $dryRun,
            'summary' => ['rows' => count($rows), 'changed' => $count('changed'), 'unchanged' => $count('unchanged'), 'errors' => $count('error')],
            'rows' => $rows,
        ];
    }
}
