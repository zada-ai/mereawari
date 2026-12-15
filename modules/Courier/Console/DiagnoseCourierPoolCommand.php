<?php

namespace Modules\Courier\Console;

use App\Models\Admin\Driver;
use Illuminate\Console\Command;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierPoolDiagnostics;

/**
 * @group Courier-Command-Diagnose-Pool
 *
 * Why is this job not on this driver's Offers list? Read-only.
 */
class DiagnoseCourierPoolCommand extends Command
{
    protected $signature = 'courier:why-not-visible {order : Order number (e.g. CR-...) or id} {driver : Driver id, or the driver\'s mobile number} {--lat= : Latitude of the driver\'s phone} {--lng= : Longitude of the driver\'s phone}';

    protected $description = 'Explain why a pooled courier job is or is not visible to a driver';

    public function handle(CourierPoolDiagnostics $diagnostics): int
    {
        $order = CourierOrder::query()->where('order_no', $this->argument('order'))->orWhere('id', $this->argument('order'))->first();
        if (! $order) {
            $this->error('No such courier job.');

            return self::FAILURE;
        }

        $key = $this->argument('driver');
        $driver = Driver::query()->whereKey($key)->first()
            ?? Driver::query()->whereHas('user', fn ($u) => $u->where('mobile', $key))->first();
        if (! $driver) {
            $this->error('No such driver.');

            return self::FAILURE;
        }

        $lat = $this->option('lat') !== null ? (float) $this->option('lat') : null;
        $lng = $this->option('lng') !== null ? (float) $this->option('lng') : null;

        $rows = $diagnostics->explain($order, $driver, $lat, $lng);
        $this->table(['', 'Check', 'Detail'], array_map(fn ($r) => [$r['ok'] ? 'OK' : 'FAIL', $r['check'], $r['detail']], $rows));

        $failed = array_filter($rows, fn ($r) => ! $r['ok']);
        $failed
            ? $this->warn(count($failed).' check(s) failed: that is why the job is not listed.')
            : $this->info('Every check passes: the job should be on this driver\'s list.');

        return self::SUCCESS;
    }
}
