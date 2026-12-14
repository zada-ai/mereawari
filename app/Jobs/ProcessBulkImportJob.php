<?php

namespace App\Jobs;

use App\Support\BulkImport\BulkImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Checks or saves one bulk-import upload. Safe to run once only: the batch status decides whether there is work. */
class ProcessBulkImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $batchId, public readonly bool $apply)
    {
    }

    public function handle(BulkImportService $service): void
    {
        $service->process($this->batchId, $this->apply);
    }

    /** The worker was killed (timeout, crash): do not leave the page waiting. */
    public function failed(Throwable $e): void
    {
        app(BulkImportService::class)->markStalled($this->batchId, 'The import did not finish (it timed out or the worker stopped). Products from finished batches were saved; uploading the same file again is safe.');
    }
}
