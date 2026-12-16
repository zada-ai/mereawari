<?php

namespace Modules\WhatsApp\Console;

use Illuminate\Console\Command;
use Modules\WhatsApp\Database\Seeders\WhatsAppConversationFlowsSeeder;

class SeedWhatsAppFlowsCommand extends Command
{
    protected $signature = 'whatsapp:seed-flows';

    protected $description = 'Re-seed WhatsApp conversation flows (root, taxi, delivery, onboarding)';

    public function handle(): int
    {
        (new WhatsAppConversationFlowsSeeder)->run();
        $this->info('Conversation flows seeded.');

        return self::SUCCESS;
    }
}
