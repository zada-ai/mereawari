<?php

namespace Modules\FoodDelivery\Console;

use App\Jobs\Notifications\SendPushNotification;
use App\Models\Admin\Driver;
use Illuminate\Console\Command;
use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Driver\Cod\SettlementLog;
use Modules\FoodDelivery\Services\DriverCodLedgerService;

/**
 * @group Food-Command-Remind-Cod-Settlements
 *
 * Cron/ops: push-notify drivers with outstanding COD cash who have not settled
 * within the configured reminder window.
 */
class RemindCodSettlementsCommand extends Command
{
    protected $signature = 'food-delivery:remind-cod-settlements';

    protected $description = 'Send COD outstanding settlement reminders to drivers';

    /** Send push reminders and log reminder_sent for eligible COD balances. */
    public function handle(DriverCodLedgerService $ledger): int
    {
        if (! $ledger->isEnabled()) {
            $this->info('COD settlement disabled.');

            return self::SUCCESS;
        }

        $hours = max(1, (int) (get_settings('food_cod_reminder_hours') ?: 24));
        $since = now()->subHours($hours);

        $balances = DriverCodBalance::query()
            ->where('outstanding_amount', '>', 0)
            ->where(function ($q) use ($since) {
                $q->whereNull('last_settlement_at')
                    ->orWhere('last_settlement_at', '<', $since);
            })
            ->get();

        $sent = 0;
        foreach ($balances as $balance) {
            $recent = SettlementLog::query()
                ->where('driver_id', $balance->driver_id)
                ->where('action', 'reminder_sent')
                ->where('created_at', '>=', $since)
                ->exists();

            if ($recent) {
                continue;
            }

            $driver = Driver::query()->with('user')->find($balance->driver_id);
            $user = $driver?->user;
            if (! $user) {
                continue;
            }

            try {
                dispatch(new SendPushNotification(
                    $user,
                    'COD settlement reminder',
                    sprintf(
                        'You have outstanding COD cash of %s. Please settle with admin.',
                        number_format((float) $balance->outstanding_amount, 2, '.', '')
                    )
                ));
            } catch (\Throwable $e) {
                $this->warn('Push failed for driver '.$balance->driver_id.': '.$e->getMessage());
            }

            SettlementLog::query()->create([
                'settlement_id' => null,
                'driver_id' => (int) $balance->driver_id,
                'action' => 'reminder_sent',
                'actor_type' => 'system',
                'actor_id' => null,
                'payload' => [
                    'outstanding' => (float) $balance->outstanding_amount,
                ],
            ]);
            $sent++;
        }

        $this->info("Sent {$sent} COD settlement reminders.");

        return self::SUCCESS;
    }
}
