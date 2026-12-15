<?php

namespace App\Support\BulkImport;

use App\Jobs\ProcessBulkImportJob;
use App\Models\BulkImportBatch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The life of one upload: store the file, check it (preview), wait for the seller's confirmation, import it, keep a
 * downloadable report of what was skipped. Checking and importing run on the queue so a big file never ties up a web
 * request; a small file runs right away so the feature also works where no queue worker is running.
 */
class BulkImportService
{
    /** Files up to this size (a couple of hundred rows) are processed during the request. */
    public const INLINE_BYTES = 102400;

    public const INLINE_PRODUCTS = 200;

    /** A ZIP of pictures up to this size may still be handled during the request. */
    public const INLINE_ZIP_BYTES = 5242880;

    public const KEEP_DAYS = 30;

    private const ROWS_SHOWN_PROBLEMS = 500;

    private const ROWS_SHOWN_OTHER = 300;

    public function __construct(
        private readonly FileReader $reader,
        private readonly BulkImportRunner $runner,
        private readonly ImageFetcher $images,
    ) {
    }

    public function start(string $module, int $storeId, ?int $userId, string $actor, UploadedFile $file, string $mode, bool $stopOnError, ?UploadedFile $pictures = null): BulkImportBatch
    {
        if (! BulkImportRegistry::has($module)) {
            throw ValidationException::withMessages(['file' => 'Bulk upload is not available here.']);
        }
        if (! in_array($mode, BulkImportRunner::MODES, true)) {
            throw ValidationException::withMessages(['mode' => 'Unknown import mode.']);
        }
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, FileReader::EXTENSIONS, true)) {
            throw ValidationException::withMessages(['file' => 'Upload a .csv, .xlsx or .json file.']);
        }
        if ($file->getSize() > FileReader::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'The file is too large ('.(FileReader::MAX_BYTES / 1048576).' MB at most).']);
        }

        if ($pictures) {
            if (strtolower($pictures->getClientOriginalExtension()) !== 'zip') {
                throw ValidationException::withMessages(['pictures' => 'The pictures must be one .zip file.']);
            }
            // Opens it (and closes it again) only to refuse a broken, huge or oversized ZIP before anything is stored.
            PictureArchive::open($pictures->getRealPath())->close();
        }

        $path = $file->storeAs("bulk-imports/$module/$storeId", Str::uuid()->toString().'.'.$ext, 'local');
        $batch = BulkImportBatch::create([
            'module' => $module,
            'store_id' => $storeId,
            'user_id' => $userId,
            'actor' => $actor,
            'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'format' => $ext,
            'file_path' => $path,
            'mode' => $mode,
            'stop_on_error' => $stopOnError,
            'status' => 'queued',
        ] + ($pictures ? [
            'zip_path' => $pictures->storeAs("bulk-imports/$module/$storeId", Str::uuid()->toString().'.zip', 'local'),
            'zip_name' => Str::limit($pictures->getClientOriginalName(), 200, ''),
        ] : []));

        $this->dispatch($batch, false, $file->getSize() <= self::INLINE_BYTES && (! $pictures || $pictures->getSize() <= self::INLINE_ZIP_BYTES));

        return $batch->refresh();
    }

    public function confirm(BulkImportBatch $batch): BulkImportBatch
    {
        $summary = $batch->summary ?? [];
        if ($batch->status !== 'previewed' || ($summary['created'] ?? 0) + ($summary['updated'] ?? 0) === 0) {
            throw ValidationException::withMessages(['batch' => 'There is nothing waiting to be saved for this upload.']);
        }
        // Only one confirmation can win, however many times the button is clicked.
        $claimed = BulkImportBatch::query()->whereKey($batch->id)->where('status', 'previewed')
            ->update(['status' => 'confirmed', 'progress_done' => 0, 'error' => null]);
        if (! $claimed) {
            throw ValidationException::withMessages(['batch' => 'This upload was already confirmed.']);
        }

        $batch->refresh();
        $zipSize = $batch->zip_path ? (int) Storage::disk('local')->size($batch->zip_path) : 0;
        $this->dispatch($batch, true, ($summary['products'] ?? PHP_INT_MAX) <= self::INLINE_PRODUCTS && $zipSize <= self::INLINE_ZIP_BYTES);

        return $batch->refresh();
    }

    private function dispatch(BulkImportBatch $batch, bool $apply, bool $inline): void
    {
        $inline ? ProcessBulkImportJob::dispatchSync($batch->id, $apply) : ProcessBulkImportJob::dispatch($batch->id, $apply);
    }

    /** Called by the job. Checks the file (preview) or saves it (apply) and records the outcome on the batch. */
    public function process(int $batchId, bool $apply): void
    {
        $batch = BulkImportBatch::query()->find($batchId);
        if (! $batch || $batch->status !== ($apply ? 'confirmed' : 'queued')) {
            return;
        }

        $batch->update(['status' => $apply ? 'importing' : 'checking', 'started_at' => now(), 'progress_done' => 0, 'progress_total' => 0, 'error' => null]);

        try {
            $table = $this->reader->read(Storage::disk('local')->path($batch->file_path), (string) $batch->format);
            $adapter = BulkImportRegistry::make($batch->module, $batch->store_id);
            $archive = $batch->zip_path ? PictureArchive::open(Storage::disk('local')->path($batch->zip_path)) : null;
            $adapter->usePictures($archive);

            $result = $this->runner->run($adapter, $table, $batch->mode, $apply, $batch->stop_on_error, function (int $done, int $total) use ($batchId) {
                BulkImportBatch::query()->whereKey($batchId)->update(['progress_done' => $done, 'progress_total' => $total]);
            });

            $warnings = $result['applied'] ? $this->downloadImages($adapter, $archive) : [];
            $unmatched = $archive ? $archive->unmatched() : [];
            if ($archive) {
                $result['summary'] += ['pictures_in_zip' => $archive->count(), 'pictures_matched' => $archive->matched(), 'pictures_unmatched' => count($unmatched), 'unmatched_pictures' => array_slice($unmatched, 0, 30)];
                $archive->close();
            }
            $this->record($batch, $result, $warnings, $apply, $unmatched);
        } catch (ValidationException $e) {
            $this->fail($batch, collect($e->errors())->flatten()->first() ?? 'The file could not be read.');
        } catch (Throwable $e) {
            report($e);
            $this->fail($batch, $apply
                ? 'The import stopped unexpectedly. Products from finished batches were saved; uploading the same file again is safe, products already saved show as unchanged.'
                : 'The file could not be checked. Please try again, or contact support if it keeps happening.');
        }
    }

    /** Last resort when the worker is killed (timeout, crash) so the page does not wait forever. */
    public function markStalled(int $batchId, string $message): void
    {
        BulkImportBatch::query()->whereKey($batchId)->whereIn('status', BulkImportBatch::IN_FLIGHT)
            ->update(['status' => 'failed', 'error' => $message, 'finished_at' => now()]);
    }

    /** @param list<string> $unmatched */
    private function record(BulkImportBatch $batch, array $result, array $warnings, bool $apply, array $unmatched = []): void
    {
        $problems = array_values(array_filter($result['rows'], fn ($r) => in_array($r['action'], ['error', 'skipped'], true)));
        $others = array_values(array_filter($result['rows'], fn ($r) => ! in_array($r['action'], ['error', 'skipped'], true)));
        $errors = array_values(array_filter($problems, fn ($r) => $r['action'] === 'error'));

        $shown = array_merge(array_slice($errors, 0, self::ROWS_SHOWN_PROBLEMS), array_slice(array_values(array_filter($problems, fn ($r) => $r['action'] === 'skipped')), 0, 50), array_slice($others, 0, self::ROWS_SHOWN_OTHER));
        usort($shown, fn ($a, $b) => $a['line'] <=> $b['line']);

        $summary = $result['summary'] + ['rows_hidden' => max(0, count($result['rows']) - count($shown)), 'warnings' => count($warnings)];

        $reportPath = null;
        if ($problems || $warnings || $unmatched) {
            $reportPath = "bulk-imports/reports/{$batch->id}.csv";
            Storage::disk('local')->put($reportPath, $this->reportCsv($problems, $warnings, $unmatched));
        }

        $status = $apply ? ($result['applied'] ? 'completed' : 'failed') : 'previewed';
        $error = $apply && ! $result['applied'] ? 'Nothing was saved: some products have problems and "save nothing if any problem" was on.' : null;

        $batch->update([
            'status' => $status,
            'summary' => $summary,
            'rows' => $shown,
            'warnings' => $warnings,
            'report_path' => $reportPath,
            'error' => $error,
            'progress_done' => $summary['products'],
            'progress_total' => $summary['products'],
            'finished_at' => now(),
        ]);

        if ($apply) {
            $this->dropFile($batch);
        }
    }

    private function fail(BulkImportBatch $batch, string $message): void
    {
        $batch->update(['status' => 'failed', 'error' => $message, 'finished_at' => now()]);
        $this->dropFile($batch);
    }

    private function dropFile(BulkImportBatch $batch): void
    {
        if ($batch->file_path) {
            Storage::disk('local')->delete($batch->file_path);
            $batch->update(['file_path' => null]);
        }
        if ($batch->zip_path) {
            Storage::disk('local')->delete($batch->zip_path);
            $batch->update(['zip_path' => null]);
        }
    }

    /** @return list<array{key: string, message: string}> */
    private function downloadImages(ImportAdapter $adapter, ?PictureArchive $archive = null): array
    {
        $dir = $adapter->imageDirectory();
        $disk = Storage::disk('local');
        $warnings = [];

        foreach ($adapter->pendingImages() as $img) {
            try {
                if (isset($img['file'])) {
                    if (! $archive) {
                        throw new ImageFetchException('the ZIP of pictures is missing');
                    }
                    [$bytes, $ext] = $archive->read($img['file'], $adapter->imageExtensions());
                    $name = Str::uuid()->toString().'.'.$ext;
                    $disk->put("$dir/$name", $bytes);
                    $old = $adapter->setImage($img['id'], $name, $img);
                } elseif ($img['url'] === null) {
                    $old = $adapter->setImage($img['id'], null, $img);
                } else {
                    [$bytes, $ext] = $this->images->fetch($img['url'], $adapter->imageExtensions());
                    $name = Str::uuid()->toString().'.'.$ext;
                    $disk->put("$dir/$name", $bytes);
                    $old = $adapter->setImage($img['id'], $name, $img);
                }
                if ($old) {
                    $disk->delete("$dir/".basename($old));
                }
            } catch (ImageFetchException $e) {
                $warnings[] = ['key' => $img['key'], 'message' => 'Image not imported ('.$e->getMessage().'): '.Str::limit((string) ($img['file'] ?? $img['url']), 120)];
            }
        }

        return $warnings;
    }

    /** @param list<string> $unmatched */
    private function reportCsv(array $problems, array $warnings, array $unmatched = []): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['line', 'item', 'result', 'details'], ',', '"', '');
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
        foreach ($problems as $r) {
            fputcsv($out, [$r['line'], $safe($r['key']), $r['action'] === 'error' ? 'not imported' : 'skipped', $safe(implode(' ', $r['errors'] ?: [$r['message'] ?? '']))], ',', '"', '');
        }
        foreach ($warnings as $w) {
            fputcsv($out, ['', $safe($w['key']), 'saved, image missing', $safe($w['message'])], ',', '"', '');
        }
        foreach ($unmatched as $file) {
            fputcsv($out, ['', $safe($file), 'picture not used', 'No product in the file matched this picture name.'], ',', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return "\xEF\xBB\xBF".$csv;
    }

    /** Remove old finished uploads, their files and reports. */
    public function prune(): int
    {
        $old = BulkImportBatch::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->whereNotIn('status', BulkImportBatch::IN_FLIGHT)->get();
        foreach ($old as $batch) {
            $batch->file_path && Storage::disk('local')->delete($batch->file_path);
            $batch->zip_path && Storage::disk('local')->delete($batch->zip_path);
            $batch->report_path && Storage::disk('local')->delete($batch->report_path);
            $batch->delete();
        }

        return $old->count();
    }
}
