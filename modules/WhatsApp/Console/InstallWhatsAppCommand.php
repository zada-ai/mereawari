<?php

namespace Modules\WhatsApp\Console;

use Illuminate\Console\Command;
use Modules\WhatsApp\Database\Seeders\WhatsAppConversationFlowsSeeder;
use Modules\WhatsApp\Database\Seeders\WhatsAppPermissionsSeeder;
use Modules\WhatsApp\Database\Seeders\WhatsAppSettingsSeeder;

class InstallWhatsAppCommand extends Command
{
    protected $signature = 'whatsapp:install {--fresh-flows : Re-seed conversation flows}';

    protected $description = 'Install WhatsApp addon settings, permissions, and Phase 1 conversation flows';

    public function handle(): int
    {
        $this->info('Seeding WhatsApp settings...');
        (new WhatsAppSettingsSeeder)->run();

        $this->info('Seeding WhatsApp permissions...');
        (new WhatsAppPermissionsSeeder)->run();

        $this->info('Seeding conversation flows...');
        (new WhatsAppConversationFlowsSeeder)->run();

        $this->info('WhatsApp addon installed. Enable it from Admin → WhatsApp → Configuration.');
        $this->line('Webhook URL: '.rtrim((string) config('app.url'), '/').config('whatsapp.webhook_path'));
        $this->warn('Run a queue worker: php artisan queue:work');

        return self::SUCCESS;
    }
}
