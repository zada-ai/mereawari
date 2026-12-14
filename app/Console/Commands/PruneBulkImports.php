<?php

namespace App\Console\Commands;

use App\Support\BulkImport\BulkImportService;
use Illuminate\Console\Command;

class PruneBulkImports extends Command
{
    protected $signature = 'bulk-import:prune';

    protected $description = 'Delete finished bulk-import uploads, files and reports older than 30 days';

    public function handle(BulkImportService $service): int
    {
        $this->info('Removed '.$service->prune().' old bulk imports.');

        return self::SUCCESS;
    }
}
