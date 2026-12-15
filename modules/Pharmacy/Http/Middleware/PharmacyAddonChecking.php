<?php

namespace Modules\Pharmacy\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PharmacyAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(config('pharmacy.setting_key', 'pharmacy-delivery-addon'));

        if ($enabled !== 1) {
            abort(403, 'Pharmacy addon is disabled.');
        }

        return $next($request);
    }
}
