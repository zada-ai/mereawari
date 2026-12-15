<?php

namespace App\Http\Controllers\Concerns;

use App\Models\BulkImportBatch;
use App\Support\BulkImport\BulkImportRegistry;
use App\Support\BulkImport\BulkImportRunner;
use App\Support\BulkImport\BulkImportService;
use App\Support\BulkImport\FileReader;
use App\Support\BulkImport\PictureArchive;
use App\Support\BulkImport\ServerLimits;
use App\Support\BulkImport\TemplateBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The bulk-import endpoints, shared by the store portal, the store app API and the admin panel. The calling controller
 * does its own sign-in and permission checks first, then says which module and branch the request is for; a batch can
 * only ever be read or confirmed by the branch it belongs to.
 */
trait ServesBulkImport
{
    /** @return array<string, mixed> */
    protected function bulkLimits(): array
    {
        return [
            'rows' => FileReader::MAX_ROWS,
            'megabytes' => FileReader::MAX_BYTES / 1048576,
            'modes' => BulkImportRunner::MODES,
            // For the pictures ZIP and the hint section: what the server allows right now.
            'zip_megabytes' => PictureArchive::MAX_TOTAL_BYTES / 1048576,
            'picture_megabytes' => PictureArchive::MAX_FILE_BYTES / 1048576,
            'zip_supported' => PictureArchive::supported(),
            'server_upload_megabytes' => ServerLimits::uploadMegabytes(),
        ];
    }

    protected function bulkTemplate(Request $request, string $module, int $storeId, string $fileBase): StreamedResponse
    {
        $format = $request->validate(['format' => 'required|in:'.implode(',', TemplateBuilder::FORMATS)])['format'];

        return app(TemplateBuilder::class)->template(BulkImportRegistry::make($module, $storeId), $format, $fileBase);
    }

    protected function bulkExport(Request $request, string $module, int $storeId, string $fileBase): StreamedResponse
    {
        $format = $request->validate(['format' => 'required|in:'.implode(',', TemplateBuilder::FORMATS)])['format'];

        return app(TemplateBuilder::class)->export(BulkImportRegistry::make($module, $storeId), $format, $fileBase);
    }

    /** Take the upload and start checking it. Small files are already checked when this returns. */
    protected function bulkStart(Request $request, string $module, int $storeId, ?int $userId, string $actor): JsonResponse
    {
        $data = $request->validate([
            'file' => 'required|file|max:'.(FileReader::MAX_BYTES / 1024),
            'mode' => 'required|in:'.implode(',', BulkImportRunner::MODES),
            'stop_on_error' => 'nullable|boolean',
            'pictures' => 'nullable|file|max:'.(PictureArchive::MAX_TOTAL_BYTES / 1024),
        ]);

        $batch = app(BulkImportService::class)->start($module, $storeId, $userId, $actor, $request->file('file'), $data['mode'], $request->boolean('stop_on_error'), $request->file('pictures'));

        return response()->json($batch->present(), 202);
    }

    protected function bulkHistory(string $module, int $storeId): JsonResponse
    {
        $batches = BulkImportBatch::query()->where('module', $module)->where('store_id', $storeId)->latest('id')->limit(15)->get();

        return response()->json(['batches' => $batches->map(fn ($b) => $b->present(false))->values()]);
    }

    protected function bulkShow(string $module, int $storeId, int $id): JsonResponse
    {
        return response()->json($this->bulkBatch($module, $storeId, $id)->present());
    }

    protected function bulkConfirm(string $module, int $storeId, int $id): JsonResponse
    {
        $batch = app(BulkImportService::class)->confirm($this->bulkBatch($module, $storeId, $id));

        return response()->json($batch->present(), 202);
    }

    protected function bulkReport(string $module, int $storeId, int $id): StreamedResponse
    {
        $batch = $this->bulkBatch($module, $storeId, $id);
        abort_unless($batch->report_path && Storage::disk('local')->exists($batch->report_path), 404, 'There is no report for this upload.');

        return Storage::disk('local')->download($batch->report_path, 'import-problems-'.$batch->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function bulkBatch(string $module, int $storeId, int $id): BulkImportBatch
    {
        return BulkImportBatch::query()->where('module', $module)->where('store_id', $storeId)->findOrFail($id);
    }
}
