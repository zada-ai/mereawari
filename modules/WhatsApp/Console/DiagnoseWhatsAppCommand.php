<?php

namespace Modules\WhatsApp\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\WhatsApp\Models\ConversationFlow;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Models\WhatsAppMessage;
use Modules\WhatsApp\Models\WhatsAppSession;

class DiagnoseWhatsAppCommand extends Command
{
    protected $signature = 'whatsapp:diagnose';

    protected $description = 'Diagnose WhatsApp webhook / queue / outbound configuration';

    public function handle(): int
    {
        $this->info('WhatsApp diagnose');
        $this->line(str_repeat('-', 48));

        $addon = (string) get_settings('whatsapp-addon');
        $this->line('Addon setting (whatsapp-addon): '.($addon === '' ? '(missing)' : $addon).($addon === '1' ? ' ✓' : ' ✗ must be 1'));

        $account = WhatsAppAccount::query()->latest('id')->first();
        if (! $account) {
            $this->error('No whatsapp_accounts row. Save Configuration in admin.');

            return self::FAILURE;
        }

        $this->line('Account id: '.$account->id);
        $this->line('Account active: '.($account->is_active ? 'yes ✓' : 'no ✗'));
        $this->line('Phone number id set: '.(filled($account->phone_number_id) ? 'yes ✓' : 'no ✗'));
        $this->line('Access token set: '.(filled($account->access_token) ? 'yes ✓' : 'no ✗'));
        $this->line('App secret set: '.(filled($account->app_secret) ? 'yes ✓' : 'no ✗'));
        $this->line('Verify token set: '.(filled($account->verify_token) ? 'yes ✓' : 'no ✗'));
        $this->line('Mode: '.$account->mode);

        $taxi = ConversationFlow::query()->where('code', 'taxi')->where('is_active', true)->count();
        $this->line('Active taxi flows: '.$taxi.($taxi > 0 ? ' ✓' : ' ✗ run php artisan whatsapp:seed-flows'));

        $queue = config('queue.default');
        $this->line('QUEUE_CONNECTION: '.$queue);
        if ($queue === 'sync') {
            $this->warn('Queue is sync — jobs run inline in the HTTP request. Prefer database/redis + queue:work.');
        }

        if (Schema::hasTable('jobs')) {
            $pending = DB::table('jobs')->count();
            $this->line('Pending jobs: '.$pending.($pending > 0 ? ' ← worker may be stopped' : ''));
        } else {
            $this->warn('jobs table missing — run migrations / use database queue');
        }

        if (Schema::hasTable('failed_jobs')) {
            $failed = DB::table('failed_jobs')->count();
            $this->line('Failed jobs: '.$failed.($failed > 0 ? ' ← php artisan queue:failed' : ''));
        }

        $this->line('Sessions: '.WhatsAppSession::query()->count());
        $this->line('Messages total: '.WhatsAppMessage::query()->count());
        $this->line('Messages inbound (24h): '.WhatsAppMessage::query()->where('direction', 'inbound')->where('created_at', '>=', now()->subDay())->count());
        $this->line('Messages outbound (24h): '.WhatsAppMessage::query()->where('direction', 'outbound')->where('created_at', '>=', now()->subDay())->count());
        $this->line('Messages failed (24h): '.WhatsAppMessage::query()->where('status', 'failed')->where('created_at', '>=', now()->subDay())->count());

        $last = WhatsAppMessage::query()->latest('id')->first();
        if ($last) {
            $this->line('Last message: #'.$last->id.' '.$last->direction.'/'.$last->type.'/'.$last->status.' at '.$last->created_at);
            if ($last->error) {
                $this->warn('Last error: '.mb_substr($last->error, 0, 200));
            }
        } else {
            $this->warn('No messages stored yet — inbound webhook/job never processed a customer message.');
        }

        $this->line(str_repeat('-', 48));
        $this->info('After sending a WhatsApp "hi", run:');
        $this->line('  tail -n 50 storage/logs/whatsapp-*.log');
        $this->line('Expect: Webhook queued for processing → then outbound sent/failed');

        return self::SUCCESS;
    }
}
