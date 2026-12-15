<?php

namespace Modules\Ecommerce\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EcommerceAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(config('ecommerce.setting_key', 'ecommerce-addon'));

        if ($enabled !== 1) {
            abort(403, 'Ecommerce addon is disabled.');
        }

        return $next($request);
    }
}
