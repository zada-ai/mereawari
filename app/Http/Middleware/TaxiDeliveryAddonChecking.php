<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TaxiDeliveryAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(config('admin_modules.taxi.setting_key', 'taxi-delivery-addon'));

        if ($enabled !== 1) {
            abort(403, 'Taxi & Delivery module is disabled.');
        }

        return $next($request);
    }
}
