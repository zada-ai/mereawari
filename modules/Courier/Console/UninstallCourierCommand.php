<?php

namespace Modules\Courier\Console;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Courier\Config\Settings as CourierSettings;
use Modules\Courier\Database\Seeders\CourierMobileAppModuleSeeder;
use Modules\Courier\Support\CourierNotificationCopy;

/**
 * @group Courier-Command-Uninstall
 *
 * Ops: remove the Courier addon's data. Rolls back every Courier migration (newest first, so the tables, the columns
 * added to shared tables, and the permissions go), then removes its settings, customer-notification wording, customer
 * app service entry, page wrappers and uploaded files. `--keep-uploads` leaves proofs, category images and dispute
 * photos on disk. Use `--force` to skip the confirmation.
 */
class UninstallCourierCommand extends Command
{
    protected $signature = 'courier:uninstall {--force : Run without confirmation} {--keep-uploads : Leave uploaded files (delivery proofs, images, dispute photos) in place}';

    protected $description = 'Remove the Courier addon (roll back its migrations, settings and files)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Uninstall the Courier addon? All courier jobs, pricing and settings are deleted and cannot be restored.', false)) {
            $this->warn('Uninstall cancelled.');

            return self::FAILURE;
        }

        $failed = $this->rollbackMigrations();

        CourierMobileAppModuleSeeder::remove();

        $this->removeSettings();
        $this->removeNotificationWording();
        $this->removePermissions();
        $this->removeWrappers();

        if (! $this->option('keep-uploads')) {
            Storage::disk('public')->deleteDirectory('courier');
            Storage::disk('public')->deleteDirectory('uploads/courier');
            Storage::disk(config('filesystems.default'))->deleteDirectory('courier');
            $this->line('Removed uploaded files (courier/, uploads/courier/).');
        }

        $this->newLine();
        if ($failed > 0) {
            $this->warn("Courier was uninstalled, but $failed migration(s) could not be rolled back (see above). Run the command again after fixing them.");

            return self::FAILURE;
        }

        $this->info('Courier addon uninstalled.');
        $this->warn('To fully remove the code: delete modules/Courier/ and remove its provider from bootstrap/providers.php');

        return self::SUCCESS;
    }

    /**
     * Run each recorded Courier migration's down(), newest first, and forget it. They were applied in several batches
     * over time, so a single batch rollback would only undo the latest.
     *
     * @return int how many could not be rolled back
     */
    private function rollbackMigrations(): int
    {
        $this->info('Rolling back Courier migrations...');
        $failed = 0;

        $files = glob(base_path('modules/Courier/Database/migrations/*.php')) ?: [];
        rsort($files);

        foreach ($files as $file) {
            $name = basename($file, '.php');
            if (! DB::table('migrations')->where('migration', $name)->exists()) {
                continue;
            }

            try {
                (require $file)->down();
                DB::table('migrations')->where('migration', $name)->delete();
                $this->line("  rolled back $name");
            } catch (\Throwable $e) {
                $failed++;
                $this->error("  could not roll back $name: ".$e->getMessage());
            }
        }

        return $failed;
    }

    private function removeSettings(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')->whereIn('name', array_unique(array_merge(['courier-delivery-addon'], CourierSettings::keys())))->delete();
        if (Schema::hasColumn('settings', 'category')) {
            DB::table('settings')->where('category', CourierSettings::CATEGORY)->delete();
        }
        Setting::clearSettingsCache();
        $this->line('Removed Courier settings.');
    }

    /** The wording rows an admin may have edited for the customer push notifications. */
    private function removeNotificationWording(): void
    {
        if (! Schema::hasTable('notification_channels')) {
            return;
        }

        $ids = DB::table('notification_channels')->whereIn('topics', array_values(CourierNotificationCopy::TOPICS))->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        if (Schema::hasTable('notification_channels_translations')) {
            DB::table('notification_channels_translations')->whereIn('notification_channel_id', $ids)->delete();
        }
        DB::table('notification_channels')->whereIn('id', $ids)->delete();
        $this->line('Removed Courier notification wording.');
    }

    /** Normally already gone with the permission migrations; this catches ones created by hand. */
    private function removePermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('permission_role')) {
            return;
        }

        $ids = DB::table('permissions')->where(fn ($q) => $q->where('slug', 'like', 'courier-%')->orWhere('slug', 'dispatcher-courier'))->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        $this->line('Removed Courier permissions.');
    }

    private function removeWrappers(): void
    {
        $dir = config('courier.wrapper_dir') ?: base_path('resources/js/Pages/courier');
        if (is_dir($dir)) {
            $this->deleteDirectory($dir);
            $this->line("Removed Inertia page wrappers: $dir");
        }
    }

    private function deleteDirectory(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.DIRECTORY_SEPARATOR.$item;
            is_dir($path) && ! is_link($path) ? $this->deleteDirectory($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
