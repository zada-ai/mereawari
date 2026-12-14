<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\Request\Request;
use App\Observers\RequestRealtimeDriverObserver;
use Illuminate\Console\Command;
use Kreait\Firebase\Contract\Database;

/**
 * Run once when switching the Realtime Database to the authenticated rules: rides that were already in
 * progress do not have requests/{id}/driver_id yet (so their driver could no longer read them), and open support
 * conversations do not have account_id yet.
 */
class BackfillRealtimeParticipants extends Command
{
    protected $signature = 'firebase:backfill-participants';

    protected $description = 'Write driver_id / owner_id / user_id onto active ride nodes and account_id onto open conversations in the Realtime Database for the authenticated rules';

    public function handle(Database $database): int
    {
        $count = 0;

        Request::query()
            ->whereNotNull('driver_id')
            ->where('is_completed', false)
            ->where('is_cancelled', false)
            ->orderBy('created_at')
            ->chunk(200, function ($rides) use (&$count, $database) {
                foreach ($rides as $ride) {
                    $node = $database->getReference('requests/' . $ride->id);

                    // Only rides that still have a node: do not create nodes for old rides.
                    if (! $node->getSnapshot()->exists()) {
                        continue;
                    }

                    RequestRealtimeDriverObserver::sync($ride);

                    if (! $node->getChild('user_id')->getSnapshot()->exists()) {
                        $node->getChild('user_id')->set((int) $ride->user_id);
                    }

                    $count++;
                }
            });

        // Open support conversations: their node needs the owner's account_id for the rules.
        $chats = 0;
        Conversation::query()->where('is_closed', false)->chunk(200, function ($conversations) use (&$chats, $database) {
            foreach ($conversations as $conversation) {
                $node = $database->getReference('conversation/' . $conversation->id);

                if ($node->getSnapshot()->exists() && ! $node->getChild('account_id')->getSnapshot()->exists()) {
                    $node->getChild('account_id')->set((int) $conversation->user_id);
                    $chats++;
                }
            }
        });

        $this->info("Updated {$count} active rides and {$chats} open conversations.");

        return self::SUCCESS;
    }
}
