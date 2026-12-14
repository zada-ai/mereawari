<?php

namespace Modules\Pharmacy\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PharmacyUserWebAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(
            config('pharmacy.user_web_setting_key', 'pharmacy-delivery-user-web-addon')
        );

        if ($enabled !== 1) {
            abort(403, 'Pharmacy customer ordering is disabled.');
        }

        return $next($request);
    }
}
