<?php

namespace Modules\Ecommerce\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Ecommerce\Models\EcommerceReturnRequest;

/**
 * @group Ecommerce-Command-Prune
 *
 * Housekeeping: deletes return photos nothing refers to any more (an upload whose request failed afterwards) once they
 * are a day old, and carts nobody has touched for months. `--dry-run` only counts.
 */
class PruneEcommerceCommand extends Command
{
    protected $signature = 'ecommerce:prune {--dry-run : Only report what would be deleted}';

    protected $description = 'Delete orphaned marketplace upload files';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $dir = 'uploads/ecommerce/returns';
        $referenced = EcommerceReturnRequest::query()->whereNotNull('photos')->pluck('photos')->flatten()->filter()->flip();

        $removed = 0;
        foreach ($disk->files($dir) as $path) {
            if ($referenced->has(basename($path)) || $disk->lastModified($path) > now()->subDay()->getTimestamp()) {
                continue;
            }
            if (! $this->option('dry-run')) {
                $disk->delete($path);
            }
            $removed++;
        }
        $this->info(($this->option('dry-run') ? 'Would delete ' : 'Deleted ')."{$removed} orphaned return photo(s).");

        // Carts nobody has touched for 90 days (with whatever they still hold), and empty ones after 30.
        $stale = DB::table('ecommerce_carts')->where('updated_at', '<', now()->subDays(90))->pluck('id');
        $empty = DB::table('ecommerce_carts')->where('updated_at', '<', now()->subDays(30))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ecommerce_cart_items')->whereColumn('ecommerce_cart_items.ecommerce_cart_id', 'ecommerce_carts.id'))->pluck('id');
        $carts = $stale->merge($empty)->unique();
        if (! $this->option('dry-run') && $carts->isNotEmpty()) {
            DB::table('ecommerce_cart_items')->whereIn('ecommerce_cart_id', $carts)->delete();
            DB::table('ecommerce_carts')->whereIn('id', $carts)->delete();
        }
        $this->info(($this->option('dry-run') ? 'Would delete ' : 'Deleted ').$carts->count().' abandoned cart(s).');

        return self::SUCCESS;
    }
}
