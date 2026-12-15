<?php

namespace Modules\Ecommerce\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EcommerceUserWebAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(config('ecommerce.user_web_setting_key', 'ecommerce-user-web-addon'));

        if ($enabled !== 1) {
            abort(403, 'Marketplace customer website is disabled.');
        }

        return $next($request);
    }
}
