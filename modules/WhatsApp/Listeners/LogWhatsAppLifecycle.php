<?php

namespace Modules\WhatsApp\Listeners;

use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\Events\WhatsAppMessageReceived;
use Modules\WhatsApp\Events\WhatsAppMessageSent;
use Modules\WhatsApp\Events\WhatsAppSessionEnded;
use Modules\WhatsApp\Events\WhatsAppSessionStarted;

class LogWhatsAppLifecycle
{
    public function messageReceived(WhatsAppMessageReceived $event): void
    {
        Log::channel('whatsapp')->info('WhatsAppMessageReceived', [
            'message_id' => $event->message->id,
            'session_id' => $event->message->session_id,
            'type' => $event->message->type,
        ]);
    }

    public function messageSent(WhatsAppMessageSent $event): void
    {
        Log::channel('whatsapp')->info('WhatsAppMessageSent', [
            'message_id' => $event->message->id,
            'session_id' => $event->message->session_id,
            'type' => $event->message->type,
            'status' => $event->message->status,
        ]);
    }

    public function sessionStarted(WhatsAppSessionStarted $event): void
    {
        Log::channel('whatsapp')->info('WhatsAppSessionStarted', [
            'session_id' => $event->session->id,
            'phone' => $event->session->phone,
        ]);
    }

    public function sessionEnded(WhatsAppSessionEnded $event): void
    {
        Log::channel('whatsapp')->info('WhatsAppSessionEnded', [
            'session_id' => $event->session->id,
            'phone' => $event->session->phone,
        ]);
    }
}
