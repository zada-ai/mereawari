<?php

namespace Modules\Ecommerce\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Ecommerce\Services\EcommerceHealthService;

/**
 * @group Ecommerce-Command-Health
 *
 * Checks the marketplace for stuck orders and returns, stock and money that do not add up. `--fix` repairs the safe cases.
 * Findings are logged (critical ones as errors) and kept for the admin dashboard banner.
 */
class HealthCheckCommand extends Command
{
    protected $signature = 'ecommerce:health {--fix : Repair stock reservations, missed sale credits and missing courier jobs}';

    protected $description = 'Check marketplace orders, returns, stock and earnings for problems';

    public function handle(EcommerceHealthService $health): int
    {
        if ((int) get_settings(config('ecommerce.setting_key', 'ecommerce-addon')) !== 1) {
            return self::SUCCESS;
        }

        if ($this->option('fix')) {
            $result = $health->fix();
            $this->info('Repaired: '.json_encode($result['fixed']));
            $report = $result['report'];
        } else {
            $report = $health->run();
        }

        if ($report['ok']) {
            $this->info('No problems found.');

            return self::SUCCESS;
        }

        foreach ($report['findings'] as $f) {
            $line = sprintf('[%s] %s: %d (e.g. %s)%s', $f['severity'], $f['code'], $f['count'], implode(', ', $f['samples']), $f['fixable'] ? ' - fixable with --fix' : '');
            $f['severity'] === 'critical' ? $this->error($line) : $this->warn($line);
            Log::log($f['severity'] === 'critical' ? 'error' : 'warning', 'Ecommerce health: '.$line);
        }

        return collect($report['findings'])->contains('severity', 'critical') ? self::FAILURE : self::SUCCESS;
    }
}
