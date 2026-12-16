<?php

namespace Modules\WhatsApp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Symfony\Component\HttpFoundation\Response;

class VerifyMetaSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $signature = (string) $request->header('X-Hub-Signature-256', '');

        if ($signature === '' || ! str_starts_with($signature, 'sha256=')) {
            Log::channel('whatsapp')->warning('Missing or invalid Meta signature header', [
                'has_header' => $request->headers->has('X-Hub-Signature-256'),
                'header_preview' => $signature !== '' ? substr($signature, 0, 20).'…' : '(empty)',
                'content_length' => strlen($request->getContent()),
                'ip' => $request->ip(),
            ]);

            return response('Invalid signature', 403);
        }

        $account = WhatsAppAccount::query()->where('is_active', true)->latest('id')->first();

        if (! $account || blank($account->app_secret)) {
            Log::channel('whatsapp')->warning('No active WhatsApp account with app secret for signature verify', [
                'account_found' => (bool) $account,
                'account_active' => (bool) ($account?->is_active),
            ]);

            return response('Invalid signature', 403);
        }

        $raw = $request->getContent();
        $expected = 'sha256='.hash_hmac('sha256', $raw, (string) $account->app_secret);

        if (! hash_equals($expected, $signature)) {
            Log::channel('whatsapp')->warning('Meta webhook signature mismatch', [
                'account_id' => $account->id,
                'content_length' => strlen($raw),
            ]);

            return response('Invalid signature', 403);
        }

        Log::channel('whatsapp')->info('Meta webhook signature OK', [
            'account_id' => $account->id,
            'content_length' => strlen($raw),
        ]);

        $request->attributes->set('whatsapp_account', $account);

        return $next($request);
    }
}
