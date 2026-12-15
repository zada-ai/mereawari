<?php

namespace App\Support\BulkImport;

/**
 * One module's side of the bulk importer. The shared pieces (file reading, dry run, per-product transactions,
 * templates) live in this folder; an adapter only knows its own table: which columns exist, how rows group into
 * products, and how one product is validated and written.
 */
interface ImportAdapter
{
    /**
     * Template and instruction definition, in file order.
     *
     * @return list<array{name: string, required: bool, type: string, description: string, example: string|int|float, allowed?: list<string>}>
     */
    public function columns(): array;

    /** @return list<list<string|int|float>> sample rows for the template, one list per row in column order */
    public function exampleRows(): array;

    /** @return array<string, list<string>> extra "Reference" sheet lists, e.g. the store's current categories */
    public function reference(): array;

    /**
     * Group file lines into products. A unit with an `error` is reported and skipped without being written.
     *
     * @param  list<array{0: int, 1: array<string, string>}>  $lines  [file line number, cells by column name]
     * @return list<array{key: string, lines: list<int>, rows: list<array<string, string>>, error?: string}>
     */
    public function group(array $lines): array;

    /**
     * Validate one unit and (inside the runner's transaction) write it.
     *
     * @return array{action: 'created'|'updated'|'unchanged'|'skipped', message?: string, changes?: array<string, array{from: mixed, to: mixed}>}
     *
     * @throws ImportRowException when the unit is invalid; nothing may have been written before it is thrown
     */
    public function apply(array $unit, string $mode): array;

    /** @return array<string, int> module specific counters for the summary, e.g. categories_created */
    public function extraSummary(): array;

    /** @return array{0: list<string>, 1: iterable<list<string|int|float|null>>} header and rows of the current catalogue in the template shape */
    public function export(): array;

    /**
     * Image URLs met while applying, handed over once the run is saved so downloading never happens inside a
     * transaction. A null url means "remove the image".
     *
     * An entry with a `file` takes that picture from the ZIP; one with a url downloads it; one with neither removes the image.
     *
     * @return list<array{id: int, url: string|null, key: string, file?: string, index?: int}>
     */
    public function pendingImages(): array;

    /** Hand over the ZIP of pictures uploaded with the file (null = none); pictures are matched by file name while applying. */
    public function usePictures(?PictureArchive $archive): void;

    /** Folder on the local disk where this module keeps its product images. */
    public function imageDirectory(): string;

    /** Image file types this module accepts (extensions). */
    public function imageExtensions(): array;

    /**
     * Point a saved product at its new image file (or none); returns the file it had before, if the caller should delete it.
     *
     * @param  array<string, mixed>  $entry  the pending-image entry this file came from (an adapter with several pictures may carry an `index`)
     */
    public function setImage(int $id, ?string $filename, array $entry = []): ?string;
}
