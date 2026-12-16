<?php

namespace Modules\WhatsApp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WhatsAppAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(config('whatsapp.setting_key', 'whatsapp-addon'));

        if ($enabled !== 1) {
            abort(403, 'WhatsApp addon is disabled.');
        }

        return $next($request);
    }
}
